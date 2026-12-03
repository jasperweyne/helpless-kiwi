<?php

namespace Tests\Unit\Entity\Activity;

use App\Entity\Activity\PriceOption;
use App\Entity\Activity\WaitlistSpot;
use App\Entity\Security\LocalAccount;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Class WaitlistSpotTest.
 *
 * @covers \App\Entity\Activity\WaitlistSpot
 *
 * @group entities
 */
class WaitlistSpotTest extends KernelTestCase
{
    protected WaitlistSpot $waitlistSpot;
    protected LocalAccount $person;
    protected PriceOption $option;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->person = new LocalAccount();
        $this->option = new PriceOption();
        $this->waitlistSpot = new WaitlistSpot($this->person, $this->option);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->waitlistSpot);
        unset($this->person);
        unset($this->option);
    }

    public function testGetPerson(): void
    {
        self::assertSame($this->person, $this->waitlistSpot->person);
    }

    public function testGetOption(): void
    {
        self::assertSame($this->option, $this->waitlistSpot->option);
    }

    public function testGetTimestamp(): void
    {
        self::assertLessThanOrEqual(new \DateTimeImmutable('now'), $this->waitlistSpot->timestamp);
        self::assertGreaterThan(new \DateTimeImmutable('-1 minute'), $this->waitlistSpot->timestamp);
    }
}
