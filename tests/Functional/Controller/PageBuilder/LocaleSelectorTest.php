<?php

declare(strict_types=1);

namespace Tests\Adeliom\SyliusHappyCMSPlugin\Functional\Controller\PageBuilder;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Adeliom\SyliusHappyCMSPlugin\Support\DatabaseSchema;
use Tests\Adeliom\SyliusHappyCMSPlugin\Support\PreviewPageFactory;

/**
 * The toolbar lets the admin switch the edited locale, unless the store has a single locale:
 * there is nothing to switch to, so the selector is hidden.
 */
final class LocaleSelectorTest extends WebTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        DatabaseSchema::reset($entityManager);
        $this->entityManager = $entityManager;
    }

    public function testSeveralLocalesShowTheSelector(): void
    {
        $toolbar = $this->openToolbar(['fr_FR', 'en_US']);

        self::assertCount(1, $toolbar->filter('#localeDropdown'));
        self::assertCount(2, $toolbar->filter('.dropdown-item[data-locale]'));
    }

    public function testASingleLocaleHidesTheSelector(): void
    {
        $toolbar = $this->openToolbar(['fr_FR']);

        self::assertCount(0, $toolbar->filter('#localeDropdown'));
        self::assertCount(0, $toolbar->filter('.dropdown-item[data-locale]'));
    }

    /**
     * @param non-empty-list<string> $localeCodes
     */
    private function openToolbar(array $localeCodes): Crawler
    {
        $factory = new PreviewPageFactory(self::getContainer(), $this->entityManager, $localeCodes);
        $page = $factory->page('ma-page');
        $this->client->loginUser($factory->admin(), 'admin');

        $crawler = $this->client->request('GET', sprintf('/admin/happy-cms-builder/sylius_happy_cms.page/%d?locale=fr_FR', $page->getId()), server: [
            'HTTP_HOST' => $this->adminHost(),
        ]);

        self::assertResponseIsSuccessful();

        return $crawler->filter('.page-builder__toolbar');
    }

    /**
     * The admin routes answer on ADMIN_HOST when it is set (see docs/contribution.md), on any host otherwise.
     */
    private function adminHost(): string
    {
        $adminHost = self::getContainer()->getParameter('admin_host');

        return is_string($adminHost) && '' !== $adminHost ? $adminHost : 'localhost';
    }
}
