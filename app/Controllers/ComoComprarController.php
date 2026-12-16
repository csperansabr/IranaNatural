<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

class ComoComprarController extends Controller
{
    public function index(): void
    {
        $meta = [
            'title'       => 'Como Comprar — Iraná Natural',
            'description' => 'Como comprar na Iraná Natural: checkout online com PIX ou cartão de crédito, envio para todo o Brasil e entrega em Porto Alegre.',
            'url'         => APP_URL . '/como-comprar',
        ];

        $this->render('como-comprar/index', compact('meta'));
    }
}
