<?php

namespace Tests\Integration\Form\Activity;

use App\Entity\Activity\Activity;
use App\Entity\Activity\PriceOption;
use App\Entity\Security\LocalAccount;
use App\Form\Activity\WaitlistSpotType;
use Doctrine\ORM\EntityManagerInterface;
use Hautelook\AliceBundle\PhpUnit\RecreateDatabaseTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * Class WaitlistSpotTypeTest.
 *
 * @covers \App\Form\Activity\WaitlistSpotType
 */
class WaitlistSpotTypeTest extends KernelTestCase
{
    use RecreateDatabaseTrait;

    protected EntityManagerInterface $em;
    protected FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->formFactory = self::getContainer()->get('form.factory');
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->em, $this->formFactory);
    }

    public function testBindValidData(): void
    {
        $person = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'reserve1@kiwi.nl']);
        $option = $this->em->getRepository(PriceOption::class)->findOneBy(['name' => 'reg_test']);
        self::assertNotNull($person);
        self::assertNotNull($option);

        $form = $this->formFactory->create(WaitlistSpotType::class, null, [
            'allowed_options' => [$option],
            'csrf_protection' => false,
        ]);
        $form->submit([
            'person' => $person->getId(),
            'option' => $option->getId(),
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($form->isValid());
        self::assertSame(['person' => $person, 'option' => $option], $form->getData());
    }

    public function testRejectsOptionNotAllowed(): void
    {
        $person = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'reserve1@kiwi.nl']);
        $allowed = $this->em->getRepository(PriceOption::class)->findOneBy(['name' => 'reg_test']);
        $other = $this->em->getRepository(PriceOption::class)->findOneBy(['activity' => $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_3'])]);
        self::assertNotNull($person);
        self::assertNotNull($allowed);
        self::assertNotNull($other);

        $form = $this->formFactory->create(WaitlistSpotType::class, null, [
            'allowed_options' => [$allowed],
            'csrf_protection' => false,
        ]);
        $form->submit([
            'person' => $person->getId(),
            'option' => $other->getId(),
        ]);

        self::assertFalse($form->get('option')->isSynchronized());
        self::assertFalse($form->isValid());
    }
}
