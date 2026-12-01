<?php

namespace App\Tests\Admin\Controller;

use App\Tests\Fixtures\Dataset;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DashboardControllerTest extends WebTestCase
{
    public function testMenuListsTheDepositTypes(): void
    {
        $client = self::createClient();
        $client->loginUser(Dataset::load(self::getContainer()->get(EntityManagerInterface::class))->admin);

        $client->request('GET', '/admin/user');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href*="/admin/deposit-type"]');
    }
}
