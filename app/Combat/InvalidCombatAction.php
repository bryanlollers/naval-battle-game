<?php

namespace App\Combat;

use DomainException;

/** The submitted action is not allowed in the current battle state. */
class InvalidCombatAction extends DomainException {}
