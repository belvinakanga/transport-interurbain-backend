# Supervision (administration)

Espace réservé au rôle `admin`, menu **Supervision** du back-office
(`/admin/supervision`). Lecture seule : les actions renvoient aux pages
existantes (suspendre une agence, la modifier, gérer son crédit).

## Pages

| Page | URL | Contenu |
|---|---|---|
| Vue d'ensemble | `/admin/supervision` | CA encaissé, commission, billets, agences actives/suspendues, nouveaux voyageurs ; alertes ; ventes par jour ; meilleures agences ; activité récente |
| Transactions | `/admin/supervision/transactions` | toutes les opérations d'argent, filtrables, export CSV |
| Agences | `/admin/supervision/agences` | une ligne par agence : ventes, commission, trajets à venir, agents, crédit (option 3), paiements à rembourser, dernière activité |
| Détail agence | `/admin/supervision/agences/{id}` | indicateurs, ventes par jour, équipe et dernière connexion, prochains départs, dernières transactions, journal ; boutons Suspendre / Réactiver / Modifier / Crédit |
| Journal d'activité | `/admin/supervision/journal` | qui a fait quoi, filtrable, export CSV |

Période : aujourd'hui, 7, 30, 90 jours ou 12 mois (`?periode=`). Les
transactions et le journal prennent `du` / `au` (30 derniers jours par
défaut).

### Alertes de la vue d'ensemble

- paiements MTN « à rembourser » (option 3) ;
- transactions MTN sans réponse depuis plus de 15 min ;
- agences actives au crédit bas (option 3 active) ;
- paiements OpenPay échoués sur la période ;
- échecs de connexion au back-office en 24 h ;
- agences actives sans aucune vente sur la période.

## Transactions

`App\Services\Supervision\FluxTransactions` réunit, dans un format commun :

| Type | Source |
|---|---|
| Vente de billets | `achats` |
| Paiement OpenPay | `paiements` |
| MTN — billet / MTN — recharge crédit | `transactions_mtn` (option 3) |
| Mouvement de crédit | `agence_credit_mouvements` (option 3) |

Statuts regroupés en **réussi / en attente / échec**. Chaque source est
limitée à 5 000 lignes par requête : réduire la période au-delà.
L'export CSV (séparateur `;`, UTF-8 avec BOM pour Excel) neutralise les
cellules commençant par `= + - @`.

## Journal d'activité

Table `journal_activites`, alimentée automatiquement :

- **`App\Observers\JournalObserver`** sur création, modification,
  suppression de : agence, trajet, réservation, achat, billet, paiement,
  utilisateur, abonnement, règlement agence, compte MTN, mouvement de
  crédit, transaction MTN ;
- **connexions** : back-office (connexion, déconnexion, échec avec
  l'e-mail saisi) et applications web/mobile (création d'un jeton Sanctum).

Chaque ligne : date, auteur et son rôle, agence concernée, action
(`trajet.cree`, `achat.statut`, `agence.suspendue`, `session.echec`…),
description lisible, champs modifiés (avant → après), IP.

Garanties :

- **passif** : l'observateur lit le modèle après coup, n'en modifie rien,
  et une erreur d'écriture du journal est seulement consignée dans les
  logs : elle ne fait jamais échouer l'opération ;
- **pas de secret** : mot de passe, clés MTN, corps de transaction, QR
  code, réponses brutes ne sont jamais écrits (seulement « modifié ») ;
- **pas de bruit** : `places_disponibles` (chaque vente), `credit_solde`
  (déjà dans le registre), `updated_at`… ne créent pas de ligne ; pour
  les paiements et transactions MTN, seul le changement de statut compte ;
- les écritures « silencieuses » (`saveQuietly`) ne sont pas journalisées.

Le journal ne remonte pas avant sa mise en place : la « dernière
activité » d'une agence ou la dernière connexion d'un agent est vide
tant que rien n'a été fait depuis.

### Volume

Une ligne par opération et par connexion. Pour purger au-delà d'un an (SQLite ; adapter la fonction de date pour MySQL) :

```sql
DELETE FROM journal_activites WHERE created_at < date('now', '-365 days');
```

## Code

| Fichier | Rôle |
|---|---|
| `app/Http/Controllers/SupervisionController.php` | les 5 pages, exports CSV, contrôle du rôle admin |
| `app/Services/Supervision/FluxTransactions.php` | transactions unifiées |
| `app/Observers/JournalObserver.php`, `app/Services/Journal.php` | journal |
| `app/Providers/AppServiceProvider.php` | branchement des observateurs et des événements de connexion |
| `resources/views/supervision/` | vues |
| `tests/Feature/SupervisionTest.php` | tests |

Mise en place : `php artisan migrate` (migration
`2026_12_27_110000_create_journal_activites_table`).
