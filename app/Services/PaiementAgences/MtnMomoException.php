<?php

namespace App\Services\PaiementAgences;

use RuntimeException;

/** Échec d'un appel à l'API MTN MoMo. Le message ne contient aucune clé. */
class MtnMomoException extends RuntimeException
{
}
