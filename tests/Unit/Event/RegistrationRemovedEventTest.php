<?php

namespace Tests\Unit\Event;

use App\Entity\Activity\Registration;
use App\Event\RegistrationRemovedEvent;
use PHPUnit\Framework\TestCase;

/**
 * Class RegistrationRemovedEventTest.
 *
 * @covers \App\Event\RegistrationRemovedEvent
 */
class RegistrationRemovedEventTest extends TestCase
{
    public function testConstructor(): void
    {
        $registration = $this->createMock(Registration::class);
        $registrationRemovedEvent = new RegistrationRemovedEvent($registration);

        self::assertSame($registration, $registrationRemovedEvent->getRegistration());
        self::assertFalse($registrationRemovedEvent->generated);

        $genRegistrationRemovedEvent = new RegistrationRemovedEvent($registration, true);

        self::assertTrue($genRegistrationRemovedEvent->generated);
    }
}
