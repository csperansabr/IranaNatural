<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

class PagamentoController extends Controller
{
    public function index(): void
    {
        $meta = [
            'title'       => 'Formas de Pagamento — Iraná Natural',
            'description' => 'Pague com PIX ou cartão de crédito no checkout online seguro da InfinitePay. Dinheiro é aceito só na retirada pessoal.',
            'url'         => APP_URL . '/pagamento',
        ];

        $this->render('pagamento/index', compact('meta'));
    }
}
