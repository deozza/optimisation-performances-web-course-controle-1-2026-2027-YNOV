<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

// Générés par l'application pour que les adresses suivent le nom de domaine du site
final class SeoController extends AbstractController
{
    #[Route('/robots.txt', name: 'app_robots')]
    public function robots(): Response
    {
        $sitemap = $this->generateUrl('app_sitemap', [], UrlGeneratorInterface::ABSOLUTE_URL);

        return new Response("User-agent: *\nAllow: /\n\nSitemap: $sitemap\n", 200, ['Content-Type' => 'text/plain']);
    }

    #[Route('/sitemap.xml', name: 'app_sitemap')]
    public function sitemap(): Response
    {
        $url = $this->generateUrl('app_carousel', [], UrlGeneratorInterface::ABSOLUTE_URL);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
            . '    <url><loc>' . htmlspecialchars($url, ENT_XML1) . '</loc></url>' . "\n"
            . '</urlset>' . "\n";

        return new Response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
