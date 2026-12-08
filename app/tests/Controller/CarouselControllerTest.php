<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Garde-fous sur les optimisations de la page /carousel.
 *
 * Prérequis : base de test remplie avec le dump (sans son "CREATE DATABASE" / "\connect",
 * sinon il s'importe dans la base principale) :
 *   docker compose exec optimization-php bin/console d:d:c --env=test
 *   sed -e '/^CREATE DATABASE/d' -e '/^\\connect/d' app/var/db.sql \
 *     | psql postgres://postgres:password@localhost/guitareboissieres_test
 *   docker compose exec optimization-php bin/console d:m:m -n --env=test
 *   docker compose exec optimization-php php bin/phpunit
 */
final class CarouselControllerTest extends WebTestCase
{
    public function testPageIsServedWithOneSqlQueryAndOptimizedImages(): void
    {
        $client = static::createClient();
        static::getContainer()->get('cache.app')->clear(); // on mesure le cas le plus défavorable : cache vide
        $client->enableProfiler();

        $crawler = $client->request('GET', '/carousel');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Cache-Control', 'max-age=300, public, s-maxage=3600');

        // Plus de N+1 : une seule requête SQL au lieu de 164
        $this->assertSame(1, $client->getProfile()->getCollector('db')->getQueryCount());

        $this->assertCount(21, $crawler->filter('section.flex-row'));

        $images = $crawler->filter('img');
        $this->assertCount(121, $images);

        foreach ($images as $i => $img) {
            // Uniquement des WebP optimisés, jamais les photos originales
            $this->assertMatchesRegularExpression('#^/assets/img/opt/.+\.webp$#', $img->getAttribute('src'));
            $this->assertNotSame('', $img->getAttribute('alt'));
            $this->assertNotSame('', $img->getAttribute('width'));
            $this->assertNotSame('', $img->getAttribute('height'));

            // La 1re image (LCP) est prioritaire, toutes les autres sont en lazy loading
            if (0 === $i) {
                $this->assertSame('high', $img->getAttribute('fetchpriority'));
                $this->assertFalse($img->hasAttribute('loading'));
            } else {
                $this->assertSame('lazy', $img->getAttribute('loading'));
            }
        }
    }

    public function testSecondVisitIsServedFromCacheWithoutSql(): void
    {
        $client = static::createClient();
        $client->request('GET', '/carousel'); // remplit le cache

        $client->enableProfiler();
        $client->request('GET', '/carousel');

        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $client->getProfile()->getCollector('db')->getQueryCount());
    }
}
