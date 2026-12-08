<?php

namespace App\Tests;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CarouselTest extends WebTestCase
{
    public function testGalleryLoadsOnlyTheFirstCoverEagerly(): void
    {
        $client = static::createClient();
        $db = static::getContainer()->get(Connection::class);
        // Never create tables or write fixtures in the configured PostgreSQL database.
        self::assertSame('pdo_sqlite', $db->getParams()['driver']);
        self::assertTrue($db->getParams()['memory'] ?? false);
        $db->executeStatement('CREATE TABLE galaxy (id TEXT, sort INTEGER, status TEXT, modele TEXT, title TEXT, description TEXT)');
        $db->executeStatement('CREATE TABLE modeles_files (id TEXT, modeles_id TEXT, directus_files_id TEXT)');
        $db->executeStatement('CREATE TABLE directus_files (id TEXT, filename_disk TEXT)');
        foreach ([
            ['a', 1, 'published', 'empty', 'Sans photo', ''],
            ['b', 2, 'published', 'm', 'V&eacute;nus', ''],
            ['c', 3, 'published', 'n', 'Mars', ''],
            ['d', 4, 'draft', 'm', 'Brouillon', ''],
        ] as $values) {
            $db->executeStatement('INSERT INTO galaxy VALUES (?, ?, ?, ?, ?, ?)', $values);
        }
        foreach ([['10', 'm', 'detail'], ['2', 'm', 'front'], ['3', 'n', 'other']] as $values) {
            $db->executeStatement('INSERT INTO modeles_files VALUES (?, ?, ?)', $values);
        }
        foreach (['front', 'other', 'detail'] as $name) {
            $db->insert('directus_files', ['id' => $name, 'filename_disk' => $name.'.JPG']);
        }

        $page = $client->request('GET', '/carousel');
        self::assertResponseIsSuccessful();
        self::assertCount(3, $page->filter('.guitar'));
        self::assertCount(0, $page->filter('.guitar')->first()->filter('img'));
        self::assertCount(1, $page->filter('img[fetchpriority="high"]:not([loading])'));
        self::assertCount(2, $page->filter('img[loading="lazy"]'));
        self::assertSame('Vénus', $page->filter('.cover')->first()->attr('alt'));
        self::assertStringEndsWith('/front.JPG-480.webp', $page->filter('.cover')->first()->attr('src'));
        self::assertStringContainsString('front.JPG-960.webp 960w', $page->filter('.cover')->first()->attr('srcset'));
        self::assertStringEndsWith('/detail.JPG-160.webp', $page->filter('.thumbnails img')->attr('src'));
    }
}
