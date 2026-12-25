<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Models\Produto;
use App\Models\Categoria;
use App\Models\Banner;
use App\Models\Depoimento;
use App\Services\SeoConteudo;

class HomeController extends Controller
{
    public function index(): void
    {
        $banners     = (new Banner())->ativos();
        $categorias  = (new Categoria())->withProductCount();
        $destaques   = (new Produto())->destaques(6);
        $depoimentos = (new Depoimento())->ativos();

        $meta = [
            'title'       => SeoConteudo::HOME['title'],
            'description' => SeoConteudo::HOME['description'],
            'url'         => APP_URL . '/',
            'schema'      => [SeoConteudo::jsonLd(SeoConteudo::lojaJsonLd()), json_encode([
                '@context'     => 'https://schema.org',
                '@type'        => 'VideoObject',
                'name'         => 'Iraná Natural — Saberes que atravessam gerações',
                'description'  => 'Chás, incensos e banhos de ervas feitos à mão, com ingredientes selecionados e o respeito que vem da ancestralidade.',
                'thumbnailUrl' => APP_URL . '/assets/video/irana-manifesto-16x9-poster.jpg',
                'contentUrl'   => APP_URL . '/assets/video/irana-manifesto-16x9.mp4',
                // ISO 8601 com hora e fuso (exigência do Google); atualizar só se o vídeo for trocado
                'uploadDate'   => '2026-12-13T12:05:30-03:00',
                'duration'     => 'PT30S',
                'publisher'    => ['@type' => 'Organization', 'name' => APP_NAME, 'url' => APP_URL],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG)],
        ];

        $this->render('home/index', compact('banners', 'categorias', 'destaques', 'depoimentos', 'meta'));
    }
}
