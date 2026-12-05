<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Models\Categoria;
use App\Models\Produto;

/**
 * Sitemap XML dinâmico (/sitemap.xml).
 * Inclui páginas institucionais, categorias com produtos ativos e todos os
 * produtos ativos, sempre com a URL canônica (APP_URL).
 */
class SitemapController extends Controller
{
    /** Páginas institucionais: caminho => [changefreq, priority] */
    private const PAGINAS = [
        '/'                     => ['weekly',  '1.0'],
        '/produtos'             => ['weekly',  '0.9'],
        '/sobre'                => ['monthly', '0.6'],
        '/como-comprar'         => ['monthly', '0.5'],
        '/pagamento'            => ['monthly', '0.4'],
        '/envio'                => ['monthly', '0.4'],
        '/garantia'             => ['monthly', '0.4'],
        '/trocas'               => ['monthly', '0.4'],
        '/contato'              => ['monthly', '0.5'],
        '/politica-privacidade' => ['yearly',  '0.3'],
    ];

    public function index(): void
    {
        $urls = [];

        foreach (self::PAGINAS as $caminho => [$freq, $prio]) {
            $urls[] = ['loc' => $caminho === '/' ? APP_URL . '/' : APP_URL . $caminho, 'lastmod' => null, 'freq' => $freq, 'prio' => $prio];
        }

        try {
            foreach ((new Categoria())->withProductCount() as $cat) {
                if ((int) $cat['total_produtos'] === 0) {
                    continue;
                }
                $urls[] = ['loc' => APP_URL . '/produtos/' . $cat['slug'], 'lastmod' => null, 'freq' => 'weekly', 'prio' => '0.8'];
            }

            foreach ((new Produto())->allAtivos() as $p) {
                $urls[] = [
                    'loc'     => APP_URL . '/produtos/' . $p['categoria_slug'] . '/' . $p['slug'],
                    'lastmod' => $p['atualizado_em'] ?? $p['criado_em'] ?? null,
                    'freq'    => 'weekly',
                    'prio'    => '0.8',
                ];
            }
        } catch (\Throwable $e) {
            // Banco indisponível: publica ao menos as páginas institucionais
            error_log('[Sitemap] ' . $e->getMessage());
        }

        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8') . "</loc>\n";
            if (!empty($u['lastmod']) && ($ts = strtotime((string) $u['lastmod']))) {
                $xml .= '    <lastmod>' . date('Y-m-d', $ts) . "</lastmod>\n";
            }
            $xml .= "    <changefreq>{$u['freq']}</changefreq>\n";
            $xml .= "    <priority>{$u['prio']}</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= "</urlset>\n";

        echo $xml;
    }
}
