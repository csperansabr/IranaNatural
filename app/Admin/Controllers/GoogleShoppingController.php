<?php
namespace Admin\Controllers;

use App\Core\Session;
use App\Models\Categoria;
use App\Models\Configuracao;
use App\Services\GoogleMerchantFeed;

/**
 * Google Shopping / Merchant Center (v8.4).
 *
 * GET  /admin/google-shopping          status do feed, diagnóstico por produto,
 *                                      marca padrão e categorias do Google
 * POST /admin/google-shopping          salva configurações (CSRF)
 * GET  /admin/google-shopping/baixar   baixa o XML atual (upload manual opcional)
 *
 * O feed em si é público e dinâmico: /feed/google.xml (FeedController).
 */
class GoogleShoppingController extends AdminController
{
    public function index(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->salvar();
            return;
        }

        $erroFeed = null;
        $dados    = null;
        try {
            $dados = (new GoogleMerchantFeed())->montar();
        } catch (\Throwable $e) {
            error_log('[GoogleShopping] ' . $e->getMessage());
            $erroFeed = 'Não foi possível montar o feed. Verifique o log de erros do servidor.';
        }

        $categorias       = (new Categoria())->findAll('', [], 'nome ASC');
        $migrationAplicada = !empty($categorias) ? array_key_exists('google_categoria_id', $categorias[0]) : true;
        $urlFeed  = APP_URL . '/feed/google.xml';
        $csrf     = Session::csrfToken();
        $flash    = $this->getFlash();

        $this->render('google-shopping/index', compact(
            'dados', 'erroFeed', 'categorias', 'migrationAplicada', 'urlFeed', 'csrf', 'flash'
        ));
    }

    public function baixar(): void
    {
        $xml = (new GoogleMerchantFeed())->xml();
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="irana-google-merchant-' . date('Ymd-His') . '.xml"');
        header('Cache-Control: no-store');
        echo $xml;
        exit;
    }

    private function salvar(): void
    {
        if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
            $this->flash('error', 'Sessão expirada. Recarregue a página e tente novamente.');
            $this->redirect('/admin/google-shopping');
            return;
        }

        $cfg   = new Configuracao();
        $marca = mb_substr(trim((string) ($_POST['google_feed_marca'] ?? '')), 0, GoogleMerchantFeed::LIMITE_MARCA);
        if ($marca === '') {
            $this->flash('error', 'Informe a marca padrão (o Google exige marca em produtos novos).');
            $this->redirect('/admin/google-shopping');
            return;
        }
        $cfg->set('google_feed_ativo', isset($_POST['google_feed_ativo']) ? '1' : '0');
        $cfg->set('google_feed_marca', $marca);

        // ID da taxonomia do Google por categoria (vazio = sem categoria Google)
        $catModel = new Categoria();
        foreach ((array) ($_POST['google_categoria'] ?? []) as $catId => $valor) {
            $valor = trim((string) $valor);
            if ($valor !== '' && !ctype_digit($valor)) {
                continue; // só aceita o ID numérico da taxonomia
            }
            try {
                $catModel->update((int) $catId, ['google_categoria_id' => $valor === '' ? null : (int) $valor]);
            } catch (\Throwable $e) {
                $this->flash('error', 'Configurações gerais salvas, mas as categorias exigem a migration v8.4 (migration_v8_4_google_merchant.sql).');
                Configuracao::resetCache();
                $this->redirect('/admin/google-shopping');
                return;
            }
        }

        Configuracao::resetCache();
        $this->flash('success', 'Configurações do Google Shopping salvas.');
        $this->redirect('/admin/google-shopping');
    }
}
