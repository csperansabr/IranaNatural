<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Services\GoogleMerchantFeed;

/**
 * Feeds de produtos para plataformas externas (v8.4).
 *
 * GET /feed/google.xml — feed RSS 2.0 (namespace g:) para o Google Merchant Center.
 * Gerado a cada requisição a partir da tabela produtos; o Merchant Center busca a
 * URL de forma agendada (configurar em Produtos > Fontes de dados > Adicionar fonte
 * > "Adicionar produtos de um arquivo" > "Inserir um link").
 */
class FeedController extends Controller
{
    public function google(): void
    {
        try {
            $xml = (new GoogleMerchantFeed())->xml();
        } catch (\Throwable $e) {
            // Falha de banco: 503 para o Google tentar de novo, em vez de um feed
            // vazio (que o Merchant Center interpretaria como "todos os produtos removidos").
            error_log('[FeedGoogle] ' . $e->getMessage());
            http_response_code(503);
            header('Retry-After: 3600');
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Feed temporariamente indisponível.';
            return;
        }

        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        header('X-Robots-Tag: noindex');
        echo $xml;
    }
}
