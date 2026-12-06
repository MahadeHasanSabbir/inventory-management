<?php

namespace App\Actions\Team;

use DomainException;

/**
 * A team rule was broken. The message is translated and safe to show the user.
 */
final class TeamActionException extends DomainException {}
