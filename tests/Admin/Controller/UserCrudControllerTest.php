<?php

namespace App\Tests\Admin\Controller;

use App\Tests\Fixtures\Dataset;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Accounts are created by registration only: the admin form has no email field.
 */
final class UserCrudControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->loginUser(Dataset::load(self::getContainer()->get(EntityManagerInterface::class))->admin);
    }

    public function testCreationIsDisabled(): void
    {
        $this->client->request('GET', '/admin/user/new');

        self::assertResponseStatusCodeSame(403);
    }

    public function testListHasNoCreationLink(): void
    {
        $this->client->request('GET', '/admin/user');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href*="/admin/user/new"]');
    }
}
