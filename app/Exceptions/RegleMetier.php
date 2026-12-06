<?php

namespace App\Exceptions;

use DomainException;

/**
 * Violation d'une règle de gestion (stock insuffisant, lot bloqué...).
 * Rendue en JSON 422 avec le message lisible par l'utilisateur.
 */
class RegleMetier extends DomainException {}
