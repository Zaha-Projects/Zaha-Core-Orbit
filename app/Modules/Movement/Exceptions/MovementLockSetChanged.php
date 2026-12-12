<?php

namespace App\Modules\Movement\Exceptions;

/**
 * The rows to lock changed between the pre-read and the locks (plan §5.2, Revision 14 item 8): for example a request
 * leg gained a booking on the trip while we waited for the trip lock. Locking it now would break the global lock
 * order, so the transaction rolls back and MovementTransaction::run() retries it. If it still happens on the last
 * attempt, the user sees this message.
 */
class MovementLockSetChanged extends IllegalMovementTransition
{
    public function __construct()
    {
        parent::__construct(__('movement.trips.errors.changed_retry'));
    }
}
