<?php

namespace App\Services\PaiementAgences;

use App\Models\Agence;
use App\Models\AgenceCompteMtn;

/**
 * Enregistrement et vérification du compte marchand MTN d'une agence.
 */
class CompteMtnService
{
    /**
     * Un champ de clé laissé vide conserve la valeur enregistrée : le
     * formulaire n'affiche jamais les clés, seulement leur forme masquée.
     * Toute modification des clés oblige à revérifier le compte.
     */
    public static function enregistrer(Agence $agence, array $donnees): AgenceCompteMtn
    {
        $compte = $agence->compteMtn ?? new AgenceCompteMtn(['agence_id' => $agence->id]);

        $compte->numero_marchand = $donnees['numero_marchand'] ?? $compte->numero_marchand;

        $clesModifiees = false;
        foreach (['subscription_key', 'api_user', 'api_key'] as $champ) {
            $valeur = trim((string) ($donnees[$champ] ?? ''));
            if ($valeur !== '') {
                $compte->{$champ} = $valeur;
                $clesModifiees = true;
            }
        }

        if ($clesModifiees) {
            $compte->actif = false;
            $compte->verifie_le = null;
            $compte->derniere_erreur = null;
        }

        $compte->save();

        return $compte;
    }

    /** Demande un jeton à MTN : s'il est délivré, les clés sont bonnes. */
    public static function tester(AgenceCompteMtn $compte): bool
    {
        try {
            (new MtnMomoClient(MtnMomoIdentifiants::pourAgence($compte)))->jeton();
        } catch (MtnMomoException $e) {
            $compte->forceFill(['actif' => false, 'verifie_le' => null, 'derniere_erreur' => $e->getMessage()])->save();
            return false;
        }

        $compte->forceFill(['actif' => true, 'verifie_le' => now(), 'derniere_erreur' => null])->save();
        return true;
    }

    public static function complet(?AgenceCompteMtn $compte): bool
    {
        return $compte && $compte->subscription_key && $compte->api_user && $compte->api_key;
    }
}
