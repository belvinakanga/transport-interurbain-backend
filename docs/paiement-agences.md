# Paiement direct aux agences (option 3) — MTN MoMo

> **Statut : intégré, désactivé.** Tant que `TOKENDE_PAIEMENT_AGENCES_ACTIF`
> vaut `false`, rien de ce qui suit n'est visible et la vente fonctionne
> exactement comme avant.

Décision du 27/12/2026, voir le document
`Tokende/documents/modele-economique-paiements.pdf`.

## Principe

- Le passager paie **directement le compte MTN MoMo de l'agence** du trajet.
  Tokende ne touche jamais l'argent des billets.
- La commission Tokende (`TOKENDE_COMMISSION_PAR_BILLET`, 80 FCFA) est
  **déduite d'un crédit** que l'agence recharge à l'avance, par MTN MoMo,
  sur le compte de Tokende.
- Crédit insuffisant ou compte MTN non vérifié : la vente en ligne de
  l'agence est refusée **avant** de prélever le passager.

```
Passager ──requesttopay (clés de l'agence)──▶ porte-monnaie de l'agence
Agence   ──requesttopay (clés de Tokende)───▶ porte-monnaie Tokende = crédit
Chaque billet vendu en ligne : crédit − commission
```

## Parcours d'un achat

1. L'application lit `GET /api/paiements-agence/configuration`. Si `actif`
   est vrai, elle utilise ce parcours ; sinon l'ancien.
2. `POST /api/paiements-agence` : même corps que `POST /api/achats` (ou
   `{ reservation_id }`), plus `telephone` (`242XXXXXXXXX`).
   - contrôles faits **avant** le prélèvement : trajet futur, places et
     sièges libres, réservation au passager et non payée, agence active,
     compte MTN vérifié, crédit ≥ commission ;
   - demande `requesttopay` envoyée avec les identifiants de l'agence ;
   - réponse `202` avec `transaction.reference` (UUID).
3. Le passager valide sur son téléphone (code PIN).
4. L'application interroge `GET /api/paiements-agence/{reference}` toutes
   les 5 s. Le serveur relit le statut chez MTN ; MTN peut aussi appeler
   `PUT /api/webhooks/mtn-momo/{reference}` (signal seulement : le statut
   est toujours relu chez MTN, le contenu du rappel n'est jamais cru).
5. Paiement réussi : la vente est créée par **`AchatController::store`
   inchangé**, appelé au nom du passager (mêmes sièges, billets, QR codes,
   notifications, règle des 72 h). Puis la commission est déduite du crédit.

### Statuts d'une transaction (`transactions_mtn.statut`)

| Statut | Sens | Côté application |
|---|---|---|
| `en_attente` | demande envoyée, pas encore validée | continuer d'interroger |
| `reussie` | payé chez MTN, vente en cours de création | continuer d'interroger |
| `finalisee` | vente créée, `transaction.achat` renseigné | succès |
| `echouee` | refusé, expiré, solde insuffisant (`message`) | échec, réessayer |
| `a_rembourser` | payé mais vente impossible (siège pris…) | échec : l'agence rembourse |
| `remboursee` | remboursement confirmé à la main | — |
| `erreur` | MTN a refusé la demande elle-même | échec, réessayer |

Avec l'option active, `POST /api/achats` et `POST /api/reservations/{id}/payer`
répondent **409** `{"code": "paiement_agence_requis"}` : plus de billet sans
paiement. Les ventes au guichet du back-office ne sont pas concernées.

## Back-office

| Page | Qui | Contenu |
|---|---|---|
| `/agent/credit` « Crédit Tokende » | agent | solde, recharge MTN, compte MTN de l'agence (saisie + test), paiements en ligne, à rembourser, registre |
| `/admin/credit-agences` « Crédit des agences » | admin | toutes les agences, soldes, paiements à rembourser |
| `/admin/credit-agences/{id}` | admin | idem agent + ajustement manuel du crédit, suspension de l'encaissement |

Le compte MTN d'une agence n'encaisse qu'après **« Tester la connexion »**
réussi (jeton MTN délivré). Modifier une clé le désactive jusqu'au prochain
test.

## Données

| Table | Rôle |
|---|---|
| `agence_comptes_mtn` | identifiants MTN de l'agence, **chiffrés** (cast `encrypted`, `APP_KEY`), jamais sérialisés |
| `agences.credit_solde` | solde courant |
| `agence_credit_mouvements` | registre : recharge, commission, ajustement ; une ligne par mouvement avec le solde après ; index uniques contre le double débit |
| `transactions_mtn` | chaque `requesttopay` (billet ou recharge) et son suivi |

> Changer `APP_KEY` rend les clés MTN illisibles : il faudrait les ressaisir.

## Code

| Fichier | Rôle |
|---|---|
| `app/Services/PaiementAgences/MtnMomoClient.php` | API Collections : jeton, `requesttopay`, statut |
| `app/Services/PaiementAgences/TransactionsMtnService.php` | initier, synchroniser, finaliser (billet / recharge) |
| `app/Services/PaiementAgences/CreditAgenceService.php` | registre du crédit |
| `app/Services/PaiementAgences/CompteMtnService.php` | enregistrement et test du compte d'une agence |
| `app/Http/Controllers/Api/PaiementAgenceController.php` | API passager |
| `app/Http/Controllers/Webhook/MtnMomoWebhookController.php` | rappel MTN |
| `app/Http/Controllers/CreditAgenceController.php` | pages agent et admin |
| `app/Http/Middleware/ExigerPaiementAgence.php` | bloque l'achat sans paiement quand l'option est active |
| `tests/Feature/PaiementAgences*Test.php` | parcours actif et inactif, MTN simulé |

## Activer

1. `php artisan migrate` (4 migrations du 27/12/2026, ajout seulement).
2. Compte MTN de Tokende (recharges) : `TOKENDE_MTN_*` dans `.env`.
3. `MTN_MOMO_BASE_URL`, `MTN_MOMO_ENVIRONNEMENT`, `MTN_MOMO_DEVISE` :
   bac à sable d'abord, puis valeurs de production fournies par MTN Congo.
4. `MTN_MOMO_CALLBACK_URL=https://<api>/api/webhooks/mtn-momo` (l'hôte doit
   être celui déclaré chez MTN).
5. `TOKENDE_PAIEMENT_AGENCES_ACTIF=true`, puis `php artisan config:clear`
   et `php artisan route:clear`.
6. Pour chaque agence : saisir son compte MTN, tester, la créditer.
7. Les applications web et mobile basculent seules (elles lisent
   `/paiements-agence/configuration`) ; aucune nouvelle version à publier
   si elles contiennent déjà ce parcours.

## Limites connues

- **MTN seulement.** Les clients Airtel Money ne peuvent pas payer en ligne
  dans ce mode (affiché « bientôt disponible » dans les applications).
- **Remboursements manuels** : un paiement « à rembourser » est remboursé
  par l'agence depuis son compte MTN, puis marqué dans le back-office. Les
  annulations de billets (> 72 h) suivent les règles actuelles ; la
  commission n'est pas rendue automatiquement.
- **Fenêtre de paiement** : les sièges ne sont pas bloqués pendant la
  validation sur le téléphone. S'ils sont pris entre-temps, la transaction
  passe « à rembourser ».
- **Ventes au guichet** : aucune commission prélevée sur le crédit.
