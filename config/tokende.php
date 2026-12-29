<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Frais de service
    |--------------------------------------------------------------------------
    |
    | Montant fixe ajouté au prix de chaque billet vendu, quel que soit le
    | trajet. C'est la part que le voyageur paie en plus du prix de
    | l'agence, et la seule que l'application lui montre.
    |
    | Ces frais se répartissent ensuite entre Tokende et l'agence. Cette
    | répartition est interne : elle ne doit jamais apparaître côté client.
    |
    | « commission » + « part_agence » doivent totaliser « par_billet ».
    |
    */

    'frais_service' => [

        /** Ce que le voyageur paie en plus, par billet. */
        'par_billet' => (float) env('TOKENDE_FRAIS_PAR_BILLET', 100),

        /** Part revenant à Tokende. */
        'commission' => (float) env('TOKENDE_COMMISSION_PAR_BILLET', 80),

        /** Part reversée à l'agence. */
        'part_agence' => (float) env('TOKENDE_PART_AGENCE_PAR_BILLET', 20),

    ],

    /*
    |--------------------------------------------------------------------------
    | Paiement direct aux agences (option 3) — MTN MoMo
    |--------------------------------------------------------------------------
    |
    | Chaque agence encaisse sur son propre compte marchand MTN MoMo. Tokende
    | ne touche jamais l'argent des billets : sa commission est déduite, à
    | chaque billet vendu, d'un crédit que l'agence recharge à l'avance.
    |
    | DÉSACTIVÉ par défaut. À faux : aucune route de paiement agence n'est
    | déclarée, les pages agent / admin n'apparaissent pas, et la vente
    | fonctionne exactement comme avant.
    |
    | Voir docs/paiement-agences.md.
    |
    */

    'paiement_agences' => [

        'actif' => filter_var(
            env('TOKENDE_PAIEMENT_AGENCES_ACTIF', false),
            FILTER_VALIDATE_BOOLEAN
        ),

        /** Sous ce solde (FCFA), l'agence est alertée. */
        'seuil_alerte' => (float) env('TOKENDE_CREDIT_SEUIL_ALERTE', 2000),

        /** Recharge minimale du crédit (FCFA). */
        'recharge_minimum' => (float) env('TOKENDE_CREDIT_RECHARGE_MINIMUM', 5000),

        'mtn' => [
            /*
             * Bac à sable : https://sandbox.momodeveloper.mtn.com, « sandbox », EUR.
             * Production : URL et environnement cible fournis par MTN Congo
             * (ex. « mtncongo »), devise XAF.
             */
            'base_url' => env('MTN_MOMO_BASE_URL', 'https://sandbox.momodeveloper.mtn.com'),
            'environnement' => env('MTN_MOMO_ENVIRONNEMENT', 'sandbox'),
            'devise' => env('MTN_MOMO_DEVISE', 'EUR'),

            /** Base des rappels MTN, ex. https://api.tokende.cg/api/webhooks/mtn-momo */
            'callback_url' => env('MTN_MOMO_CALLBACK_URL'),

            /** Compte Collections de Tokende : reçoit les recharges de crédit. */
            'tokende' => [
                'subscription_key' => env('TOKENDE_MTN_SUBSCRIPTION_KEY'),
                'api_user' => env('TOKENDE_MTN_API_USER'),
                'api_key' => env('TOKENDE_MTN_API_KEY'),
            ],
        ],
    ],

];
