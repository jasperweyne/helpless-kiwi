<?php

namespace App\Event;

use App\Entity\Activity\Registration;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * The registration.offered event is dispatched each time a person offers the
 * ticket of their registration for transfer to someone else.
 */
class RegistrationOfferedEvent extends Event
{
    public const NAME = 'registration.offered';

    public function __construct(
        public readonly Registration $registration,
    ) {
    }

    public function getRegistration(): Registration
    {
        return $this->registration;
    }
}
