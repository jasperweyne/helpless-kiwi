<?php

namespace Tests\Unit\Event;

use App\Entity\Activity\Registration;
use App\Event\RegistrationOfferedEvent;
use PHPUnit\Framework\TestCase;

/**
 * Class RegistrationOfferedEventTest.
 *
 * @covers \App\Event\RegistrationOfferedEvent
 */
class RegistrationOfferedEventTest extends TestCase
{
    public function testConstructor(): void
    {
        $registration = $this->createMock(Registration::class);
        $registrationOfferedEvent = new RegistrationOfferedEvent($registration);

        self::assertSame($registration, $registrationOfferedEvent->getRegistration());
    }
}
