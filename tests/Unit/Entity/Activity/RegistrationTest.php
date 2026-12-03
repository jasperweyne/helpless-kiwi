<?php

namespace Tests\Unit\Entity\Activity;

use App\Entity\Activity\Activity;
use App\Entity\Activity\ExternalRegistrant;
use App\Entity\Activity\PriceOption;
use App\Entity\Activity\Registration;
use App\Entity\Security\LocalAccount;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Class RegistrationTest.
 *
 * @covers \App\Entity\Activity\Registration
 *
 * @group entities
 */
class RegistrationTest extends KernelTestCase
{
    protected Registration $registration;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        /* @todo Correctly instantiate tested object to use it. */
        $this->registration = new Registration();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->registration);
    }

    public function testGetId(): void
    {
        $expected = '42';
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('id');
        $property->setAccessible(true);
        $property->setValue($this->registration, $expected);
        self::assertSame($expected, $this->registration->getId());
    }

    public function testSetId(): void
    {
        $expected = '42';
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('id');
        $property->setAccessible(true);
        $this->registration->setId($expected);
        self::assertSame($expected, $property->getValue($this->registration));
    }

    public function testGetOption(): void
    {
        $expected = new PriceOption();
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('option');
        $property->setAccessible(true);
        $property->setValue($this->registration, $expected);
        self::assertSame($expected, $this->registration->getOption());
    }

    public function testSetOption(): void
    {
        $expected = new PriceOption();
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('option');
        $property->setAccessible(true);
        $this->registration->setOption($expected);
        self::assertSame($expected, $property->getValue($this->registration));
    }

    public function testGetPerson(): void
    {
        $expected = new LocalAccount();
        $expected->setEmail('john@doe.eyes');
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('person');
        $property->setAccessible(true);
        $property->setValue($this->registration, $expected);
        self::assertSame($expected, $this->registration->getPerson());
    }

    public function testSetPerson(): void
    {
        $expected = new LocalAccount();
        $expected->setEmail('john@doe.eyes');
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('person');
        $property->setAccessible(true);
        $this->registration->setPerson($expected);
        self::assertSame($expected, $this->registration->getPerson());
    }

    public function testSetPersonExternal(): void
    {
        $expected = new ExternalRegistrant();
        $expected->setEmail('john@doe.eyes');
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('person');
        $property->setAccessible(true);
        $this->registration->setPerson($expected);
        self::assertSame($expected, $this->registration->getPerson());
    }

    public function testGetActivity(): void
    {
        $expected = new Activity();
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('activity');
        $property->setAccessible(true);
        $property->setValue($this->registration, $expected);
        self::assertSame($expected, $this->registration->getActivity());
    }

    public function testSetActivity(): void
    {
        $expected = new Activity();
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('activity');
        $property->setAccessible(true);
        $this->registration->setActivity($expected);
        self::assertSame($expected, $property->getValue($this->registration));
    }

    public function testGetNewDate(): void
    {
        $expected = new \DateTime();
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('newdate');
        $property->setAccessible(true);
        $property->setValue($this->registration, $expected);
        self::assertSame($expected, $this->registration->getNewDate());
    }

    public function testSetNewDate(): void
    {
        $expected = new \DateTime();
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('newdate');
        $property->setAccessible(true);
        $this->registration->setNewDate($expected);
        self::assertSame($expected, $property->getValue($this->registration));
    }

    public function testGetDeleteDate(): void
    {
        $expected = new \DateTime();
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('deletedate');
        $property->setAccessible(true);
        $property->setValue($this->registration, $expected);
        self::assertSame($expected, $this->registration->getDeleteDate());
    }

    public function testSetDeleteDate(): void
    {
        $expected = new \DateTime();
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('deletedate');
        $property->setAccessible(true);
        $this->registration->setDeleteDate($expected);
        self::assertSame($expected, $property->getValue($this->registration));
    }

    public function testGetPresent(): void
    {
        $expected = null;
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('present');
        $property->setAccessible(true);
        $property->setValue($this->registration, $expected);
        self::assertSame($expected, $this->registration->getPresent());
    }

    public function testSetPresent(): void
    {
        $expected = null;
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('present');
        $property->setAccessible(true);
        $this->registration->setPresent($expected);
        self::assertSame($expected, $property->getValue($this->registration));
    }

    public function testGetComment(): void
    {
        $expected = 'TestComment';
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('comment');
        $property->setAccessible(true);
        $property->setValue($this->registration, $expected);
        self::assertSame($expected, $this->registration->getComment());
    }

    public function testSetComment(): void
    {
        $expected = 'TestComment';
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('comment');
        $property->setAccessible(true);
        $this->registration->setComment($expected);
        self::assertSame($expected, $property->getValue($this->registration));
    }

    public function testIsTransferableDefault(): void
    {
        self::assertFalse($this->registration->isTransferable());
        self::assertNull($this->registration->getTransferableSince());
    }

    public function testSetTransferable(): void
    {
        $result = $this->registration->setTransferable(true);

        self::assertSame($this->registration, $result);
        self::assertTrue($this->registration->isTransferable());
        self::assertInstanceOf(\DateTime::class, $this->registration->getTransferableSince());
    }

    public function testSetTransferableKeepsOriginalTimestamp(): void
    {
        $expected = new \DateTime('-1 day');
        $property = (new \ReflectionClass(Registration::class))
            ->getProperty('transferableSince');
        $property->setValue($this->registration, $expected);

        $this->registration->setTransferable(true);
        self::assertSame($expected, $this->registration->getTransferableSince());
    }

    public function testSetNotTransferable(): void
    {
        $this->registration->setTransferable(true);
        $this->registration->setTransferable(false);

        self::assertFalse($this->registration->isTransferable());
        self::assertNull($this->registration->getTransferableSince());
    }
}
