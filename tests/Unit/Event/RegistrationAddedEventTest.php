<?php

namespace Tests\Unit\Event;

use App\Entity\Activity\Registration;
use App\Event\RegistrationAddedEvent;
use PHPUnit\Framework\TestCase;

/**
 * Class RegistrationAddedEventTest.
 *
 * @covers \App\Event\RegistrationAddedEvent
 */
class RegistrationAddedEventTest extends TestCase
{
    public function testConstructor(): void
    {
        $registration = $this->createMock(Registration::class);
        $registrationAddedEvent = new RegistrationAddedEvent($registration);

        self::assertSame($registration, $registrationAddedEvent->getRegistration());
        self::assertFalse($registrationAddedEvent->generated);

        $genRegistrationAddedEvent = new RegistrationAddedEvent($registration, true);

        self::assertTrue($genRegistrationAddedEvent->generated);
    }
}
