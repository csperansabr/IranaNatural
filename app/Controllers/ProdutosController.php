<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Helper;
use App\Models\Produto;
use App\Models\Categoria;
use App\Services\SeoConteudo;

class ProdutosController extends Controller
{
    private Produto   $produto;
    private Categoria $categoria;

    public function __construct()
    {
        $this->produto   = new Produto();
        $this->categoria = new Categoria();
    }

    public function index(): void
    {
        $categorias = $this->categoria->withProductCount();
        $produtos   = $this->produto->allAtivos();

        $meta = [
            'title'       => SeoConteudo::PRODUTOS['title'],
            'description' => SeoConteudo::PRODUTOS['description'],
            'url'         => APP_URL . '/produtos',
            'schema'      => SeoConteudo::jsonLd(SeoConteudo::breadcrumbJsonLd([
                ['nome' => 'Início', 'url' => APP_URL . '/'],
                ['nome' => 'Produtos'],
            ])),
        ];

        $this->render('produtos/index', compact('categorias', 'produtos', 'meta'));
    }

    public function categoria(string $catSlug): void
    {
        $cat = $this->categoria->findBySlug($catSlug);
        if (!$cat) { $this->notFound(); return; }

        // O banco compara slug sem diferenciar maiúsculas: /produtos/BANHOS acharia a
        // categoria. Redireciona para a URL canônica em vez de servir duplicata (v8.8).
        if ($cat['slug'] !== $catSlug) {
            self::redirecionar301(APP_URL . '/produtos/' . $cat['slug']);
        }
        $catSlug = $cat['slug'];

        $produtos   = $this->produto->allAtivos((int)$cat['id']);
        $categorias = $this->categoria->withProductCount();

        // SEO da categoria (v8.6): campos do painel > texto padrão do código > nome/descrição do cadastro
        $seoCat = SeoConteudo::categoria($catSlug);
        $titulo = trim((string)($cat['seo_titulo'] ?? ''));
        $descr  = trim((string)($cat['seo_descricao'] ?? ''));

        // Categoria sem produto ativo (ex.: Escalda Pés enquanto vazia): fora do índice
        $semProdutos = empty($produtos);
        if ($semProdutos) {
            header('X-Robots-Tag: noindex, follow');
        }

        $meta = [
            'robots'      => $semProdutos ? 'noindex, follow' : null,
            'title'       => $titulo !== '' ? self::tituloComMarca($titulo)
                             : ($seoCat['title'] ?? self::tituloComMarca($cat['nome'])),
            'description' => $descr !== '' ? $descr
                             : ($seoCat['description'] ?? ($cat['descricao'] ?: "Produtos da categoria {$cat['nome']} da Iraná Natural.")),
            'url'         => APP_URL . '/produtos/' . $catSlug,
            'schema'      => SeoConteudo::jsonLd(SeoConteudo::breadcrumbJsonLd([
                ['nome' => 'Início', 'url' => APP_URL . '/'],
                ['nome' => 'Produtos', 'url' => APP_URL . '/produtos'],
                ['nome' => $cat['nome']],
            ])),
        ];

        $this->render('produtos/index', compact('cat', 'seoCat', 'produtos', 'categorias', 'meta'));
    }

    public function show(string $catSlug, string $slug): void
    {
        $produto = $this->produto->findBySlug($slug);
        if (!$produto) { $this->notFound(); return; }

        // Caixa diferente (/produtos/banhos/ALVORADA) ou categoria errada/antiga
        // (/produtos/incensos/alvorada): 301 para a URL canônica do banco (v8.8).
        if ($produto['slug'] !== $slug || $produto['categoria_slug'] !== $catSlug) {
            self::redirecionar301(APP_URL . '/produtos/' . $produto['categoria_slug'] . '/' . $produto['slug']);
        }

        $imagens    = $this->produto->getImagens((int)$produto['id']);
        $relacionados = $this->produto->relacionados((int)$produto['id'], (int)$produto['categoria_id']);

        $imagemUrl = !empty($imagens) ? Helper::upload($imagens[0]['caminho']) : APP_URL . '/assets/images/og-default.jpg';
        $imagensUrl = $imagens ? array_map(fn($i) => Helper::upload($i['caminho']), $imagens) : [$imagemUrl];

        $meta = [
            'title'       => self::tituloComMarca($produto['seo_titulo'] ?: $produto['nome']),
            'description' => $produto['seo_descricao'] ?: ($produto['descricao_curta'] ?: APP_SLOGAN),
            'url'         => APP_URL . '/produtos/' . $catSlug . '/' . $slug,
            'image'       => $imagemUrl,
            'og_type'     => 'product',
            'schema'      => [SeoConteudo::jsonLd(SeoConteudo::produtoJsonLd(
                $produto, APP_URL . '/produtos/' . $catSlug . '/' . $slug, $imagensUrl
            )), SeoConteudo::jsonLd(SeoConteudo::breadcrumbJsonLd([
                ['nome' => 'Início', 'url' => APP_URL . '/'],
                ['nome' => 'Produtos', 'url' => APP_URL . '/produtos'],
                ['nome' => $produto['categoria_nome'], 'url' => APP_URL . '/produtos/' . $catSlug],
                ['nome' => $produto['nome']],
            ]))],
        ];

        $this->render('produtos/show', compact('produto', 'imagens', 'relacionados', 'meta'));
    }

    /** Redirecionamento permanente para a URL canônica (encerra a requisição). */
    private static function redirecionar301(string $url): void
    {
        header('Location: ' . $url, true, 301);
        exit;
    }

    /**
     * Acrescenta " — Iraná Natural" ao título, exceto quando o título SEO
     * cadastrado já contém a marca (evita "... | Iraná Natural — Iraná Natural").
     */
    private static function tituloComMarca(string $titulo): string
    {
        $titulo = trim($titulo);
        if (mb_stripos($titulo, APP_NAME) !== false) {
            return $titulo;
        }
        return $titulo . ' — ' . APP_NAME;
    }
}
