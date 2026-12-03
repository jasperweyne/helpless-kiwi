<?php

namespace Tests\Unit\Repository;

use App\Entity\Activity\Activity;
use App\Entity\Activity\PriceOption;
use App\Entity\Activity\Registration;
use App\Repository\RegistrationRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use Hautelook\AliceBundle\PhpUnit\RecreateDatabaseTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Class RegistrationRepositoryTest.
 *
 * @covers \App\Repository\RegistrationRepository
 */
class RegistrationRepositoryTest extends KernelTestCase
{
    use RecreateDatabaseTrait;

    protected ObjectManager $em;
    protected RegistrationRepository $registrationRepository;
    protected ManagerRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $kernel = self::bootKernel();

        $this->registry = self::getContainer()->get(ManagerRegistry::class);
        $this->registrationRepository = new RegistrationRepository($this->registry);

        $this->em = $kernel->getContainer()
            ->get('doctrine')
            ->getManager();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->registrationRepository);
        unset($this->registry);
    }

    public function testFindDeregistrations(): void
    {
        /* @todo This test is incomplete. */
        self::markTestIncomplete();
    }

    public function testFindAvailableTicketsNone(): void
    {
        $option = $this->em->getRepository(Registration::class)->findOneBy([])?->getOption();
        self::assertNotNull($option);

        self::assertSame([], $this->registrationRepository->findAvailableTickets($option));
    }

    public function testFindAvailableTickets(): void
    {
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_3']);
        self::assertNotNull($activity);
        $registrations = $this->em->getRepository(Registration::class)->findBy(['activity' => $activity]);
        self::assertCount(2, $registrations);
        [$older, $newer] = $registrations;
        $option = $older->getOption();
        self::assertNotNull($option);
        self::assertSame($option, $newer->getOption());

        // Mark both registrations as transferable, the oldest offer should come first
        $property = (new \ReflectionClass(Registration::class))->getProperty('transferableSince');
        $property->setValue($newer, new \DateTime('-1 hour'));
        $property->setValue($older, new \DateTime('-2 hours'));

        // A deleted registration should never be offered
        $deleted = (new Registration())
            ->setActivity($activity)
            ->setOption($option)
            ->setTransferable(true)
            ->setDeleteDate(new \DateTime());
        $this->em->persist($deleted);

        // A registration for another option should never be offered
        $otherOption = (new PriceOption())->setName('other')->setPrice(0)->setDetails([])->setConfirmationMsg('');
        $activity->addOption($otherOption);
        $other = (new Registration())
            ->setActivity($activity)
            ->setOption($otherOption)
            ->setTransferable(true);
        $this->em->persist($otherOption);
        $this->em->persist($other);
        $this->em->flush();

        $result = $this->registrationRepository->findAvailableTickets($option);

        self::assertSame([$older, $newer], $result);
    }
}
