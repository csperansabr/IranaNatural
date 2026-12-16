<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Mailer;
use App\Core\RateLimit;
use App\Core\Session;

class ContatoController extends Controller
{
    public function index(): void
    {
        $flash = Session::flash('contato_ok');
        $erro  = Session::flash('contato_erro');
        $csrf  = Session::csrfToken();

        $meta = [
            'title'       => 'Contato e WhatsApp — ' . APP_NAME,
            'description' => 'Fale com a Iraná Natural pelo WhatsApp (51) 99229-6036, por e-mail ou pelo formulário. Atendimento de segunda a sexta das 9h às 18h e sábado das 9h às 13h.',
            'url'         => APP_URL . '/contato',
        ];
        $this->render('contato/index', compact('meta', 'flash', 'erro', 'csrf'));
    }

    public function enviar(): void
    {
        if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
            Session::flash('contato_erro', 'Erro de segurança. Recarregue a página e tente novamente.');
            $this->redirect(APP_URL . '/contato');
            return;
        }

        // Rate limit: 5 envios por IP por hora (anti-spam)
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (!RateLimit::allow('contato_ip', $ip, 5, 3600)) {
            Session::flash('contato_erro', 'Muitos envios recentes. Aguarde alguns minutos ou use o WhatsApp.');
            $this->redirect(APP_URL . '/contato');
            return;
        }

        $nome    = trim($_POST['nome']    ?? '');
        $email   = trim($_POST['email']   ?? '');
        $assunto = trim($_POST['assunto'] ?? '');
        $mensagem= trim($_POST['mensagem']?? '');

        if (!$nome || !$email || !$mensagem || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('contato_erro', 'Preencha todos os campos corretamente.');
            $this->redirect(APP_URL . '/contato');
            return;
        }

        // E-mail em texto puro: sem htmlspecialchars (geraria "&amp;" visível).
        // Cabeçalhos são montados e saneados pelo Mailer; o visitante vai no Reply-To.
        $assunto = mb_substr(str_replace(["\r", "\n"], ' ', $assunto), 0, 150);
        $corpo   = "Nome: {$nome}\nE-mail: {$email}\nAssunto: {$assunto}\n\nMensagem:\n{$mensagem}";
        $titulo  = '[Site] ' . ($assunto !== '' ? $assunto : 'Contato');

        $enviado = Mailer::enviar(EMAIL_CONTATO, $titulo, $corpo, false, $email, Mailer::copiaLoja());
        Mailer::registrarLog('contato', 0, EMAIL_CONTATO, $titulo, $enviado);

        if ($enviado) {
            RateLimit::hit('contato_ip', $ip, 3600);
            Session::flash('contato_ok', 'Mensagem enviada com sucesso! Em breve entraremos em contato.');
        } else {
            Session::flash('contato_erro', 'Não foi possível enviar a mensagem. Tente pelo WhatsApp.');
        }

        $this->redirect(APP_URL . '/contato');
    }
}
