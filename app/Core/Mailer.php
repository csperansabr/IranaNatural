<?php
namespace App\Core;

class Mailer
{
    // ── Public API ───────────────────────────────────────────────────────────

    /** Último erro de envio (vazio se o último envio deu certo). Usado em registrarLog(). */
    private static string $ultimoErro = '';

    public static function ultimoErro(): string
    {
        return self::$ultimoErro;
    }

    /** Cópias (Cc) efetivamente usadas no último envio, separadas por vírgula. Usado em registrarLog(). */
    private static string $ultimaCopia = '';

    /**
     * Endereços que vão em cópia nos e-mails de pedido, status, pagamento e contato
     * (MAIL_CC_LOJA em config/mail.php). Vazio se a cópia estiver desligada.
     *
     * NÃO usar em recuperação de senha, login, 2FA, convite de admin nem teste de SMTP:
     * esses e-mails carregam link/código de acesso e só podem chegar ao titular.
     *
     * @return string[]
     */
    public static function copiaLoja(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', MAIL_CC_LOJA))));
    }

    /**
     * Envia um e-mail para UM destinatário principal, com cópias (Cc) opcionais.
     *
     * Transporte definido em config/mail.php (MAIL_DRIVER = smtp | mail | log).
     * Nunca lança exceção: retorna false e guarda o motivo em ultimoErro().
     *
     * @param bool        $html    true = text/html, false = text/plain
     * @param string|null $replyTo padrão EMAIL_CONTATO
     * @param string[]    $cc      cópias; inválidas, repetidas ou iguais ao destinatário são descartadas.
     *                             Uma cópia recusada pelo SMTP não impede o envio ao destinatário
     *                             (fica anotada em ultimoErro()).
     */
    public static function enviar(
        string  $para,
        string  $assunto,
        string  $corpo,
        bool    $html = true,
        ?string $replyTo = null,
        array   $cc = []
    ): bool {
        self::$ultimoErro  = '';
        self::$ultimaCopia = '';

        $para    = self::limparEndereco($para);
        $replyTo = self::limparEndereco($replyTo ?? EMAIL_CONTATO);
        $from    = self::limparEndereco(MAIL_FROM_ADDRESS);
        if ($para === '' || $from === '') {
            self::$ultimoErro = 'Destinatário ou remetente inválido.';
            return false;
        }

        // Cópias: saneadas, sem repetição e sem duplicar o destinatário principal
        $copias = [];
        foreach ($cc as $endereco) {
            $endereco = self::limparEndereco((string) $endereco);
            $chave    = strtolower($endereco);
            if ($endereco !== '' && $chave !== strtolower($para) && !isset($copias[$chave])) {
                $copias[$chave] = $endereco;
            }
        }
        $copias = array_values($copias);
        self::$ultimaCopia = implode(', ', $copias);

        $mensagem = self::montarMensagem($from, $para, $replyTo, $assunto, $corpo, $html, $copias);

        if (MAIL_DRIVER === 'log') {
            $ok = @file_put_contents(
                LOG_DIR . '/mail.log',
                '==== ' . date('Y-m-d H:i:s') . " → {$para}"
                    . ($copias ? ' (cc: ' . self::$ultimaCopia . ')' : '') . "\r\n{$mensagem}\r\n",
                FILE_APPEND | LOCK_EX
            ) !== false;
            if (!$ok) self::$ultimoErro = 'Não foi possível gravar storage/logs/mail.log';
            return $ok;
        }

        if (MAIL_DRIVER === 'smtp') {
            try {
                $recusadas = self::smtp()->enviar($from, $para, $mensagem, $copias);
                if ($recusadas) {
                    self::$ultimoErro = 'Cópia recusada pelo SMTP: ' . implode('; ', $recusadas);
                    error_log('[Mailer] ' . self::$ultimoErro);
                }
                return true;
            } catch (\Throwable $e) {
                self::$ultimoErro = 'SMTP: ' . $e->getMessage();
                error_log('[Mailer] ' . self::$ultimoErro);
                if (!MAIL_FALLBACK_MAIL) {
                    return false;
                }
            }
        } elseif (MAIL_DRIVER !== 'mail') {
            self::$ultimoErro = 'MAIL_DRIVER inválido: ' . MAIL_DRIVER;
            error_log('[Mailer] ' . self::$ultimoErro);
            return false;
        }

        // PHP mail(): driver "mail" ou fallback após falha SMTP.
        // O cabeçalho Cc permanece nos cabeçalhos extras; o sendmail (-t) entrega a cópia.
        [$cabecalhos, $corpoCodificado] = explode("\r\n\r\n", $mensagem, 2);
        $cabecalhos = preg_replace('/^(To|Subject): .*(\r\n[ \t].*)*\r\n/m', '', $cabecalhos . "\r\n");
        $ok = @mail($para, self::codificarCabecalho($assunto), $corpoCodificado, rtrim($cabecalhos), '-f' . $from);
        if (!$ok) {
            self::$ultimoErro = trim(self::$ultimoErro . ' | mail() retornou false', ' |');
        } elseif (self::$ultimoErro !== '') {
            self::$ultimoErro .= ' | enviado via mail() (fallback)';
        }
        return $ok;
    }

    private static function smtp(): SmtpClient
    {
        $helo = parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost';
        return new SmtpClient(
            MAIL_HOST,
            MAIL_PORT,
            MAIL_ENCRYPTION,
            MAIL_USERNAME,
            (string) env('MAIL_PASSWORD', ''),
            MAIL_TIMEOUT,
            $helo
        );
    }

    /** Monta a mensagem RFC 5322 (CRLF, corpo em base64, cabeçalhos UTF-8 codificados). */
    private static function montarMensagem(
        string $from, string $para, string $replyTo, string $assunto, string $corpo, bool $html,
        array $copias = []
    ): string {
        $dominio = substr(strrchr($from, '@') ?: '@localhost', 1);
        $cabecalhos = [
            'Date: ' . date('r'),
            'From: ' . self::codificarCabecalho(MAIL_FROM_NAME) . ' <' . $from . '>',
            'To: <' . $para . '>',
            'Subject: ' . self::codificarCabecalho($assunto),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $dominio . '>',
            'MIME-Version: 1.0',
            'Content-Type: ' . ($html ? 'text/html' : 'text/plain') . '; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        if ($copias) {
            array_splice($cabecalhos, 3, 0, ['Cc: ' . implode(', ', array_map(fn($c) => '<' . $c . '>', $copias))]);
        }
        if ($replyTo !== '') {
            array_splice($cabecalhos, 3, 0, ['Reply-To: <' . $replyTo . '>']);
        }
        $corpo = str_replace(["\r\n", "\r"], "\n", $corpo);
        $corpo = str_replace("\n", "\r\n", $corpo);
        return implode("\r\n", $cabecalhos) . "\r\n\r\n"
             . rtrim(chunk_split(base64_encode($corpo), 76, "\r\n")) . "\r\n";
    }

    /** Valida o endereço e remove qualquer quebra de linha (anti header injection). */
    private static function limparEndereco(string $email): string
    {
        $email = trim(str_replace(["\r", "\n", '<', '>'], '', $email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /** RFC 2047 (B-encoding) quebrando em palavras de até 75 caracteres, sem cortar UTF-8. */
    private static function codificarCabecalho(string $texto): string
    {
        $texto = str_replace(["\r", "\n"], ' ', $texto);
        if (preg_match('/^[\x20-\x7E]*$/', $texto)) {
            return $texto;
        }
        $palavras = [];
        $bloco    = '';
        foreach (preg_split('//u', $texto, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            if (strlen($bloco . $char) > 45) {      // 45 bytes → 60 chars em base64
                $palavras[] = '=?UTF-8?B?' . base64_encode($bloco) . '?=';
                $bloco = '';
            }
            $bloco .= $char;
        }
        if ($bloco !== '') {
            $palavras[] = '=?UTF-8?B?' . base64_encode($bloco) . '?=';
        }
        return implode("\r\n ", $palavras);
    }

    /** Pedido criado — notifica o cliente (com link de pagamento se disponível) */
    public static function pedidoCliente(array $pedido, array $itens, array $cliente, string $checkoutUrl = ''): bool
    {
        if (empty($cliente['email'])) return false;
        $html    = self::templatePedido($pedido, $itens, $cliente, 'cliente', $checkoutUrl);
        $assunto = 'Pedido recebido — #' . $pedido['numero'] . ' — ' . APP_NAME;
        $ok      = self::enviar($cliente['email'], $assunto, $html, cc: self::copiaLoja());
        self::registrarLog('pedido_criado_cliente', (int)($pedido['id'] ?? 0), $cliente['email'], $assunto, $ok);
        return $ok;
    }

    /** Reenvio do link de pagamento ao cliente para pedidos aguardando pagamento */
    public static function reenviarLinkPagamento(array $pedido, array $itens, array $cliente, string $checkoutUrl): bool
    {
        if (empty($cliente['email'])) return false;
        $html    = self::templatePedido($pedido, $itens, $cliente, 'cliente', $checkoutUrl);
        $assunto = 'Link de pagamento — Pedido #' . $pedido['numero'] . ' — ' . APP_NAME;
        $ok      = self::enviar($cliente['email'], $assunto, $html, cc: self::copiaLoja());
        self::registrarLog('link_pagamento_reenvio', (int)($pedido['id'] ?? 0), $cliente['email'], $assunto, $ok);
        return $ok;
    }

    /** Pedido criado — notifica a loja */
    public static function pedidoLoja(array $pedido, array $itens, array $cliente): bool
    {
        $html    = self::templatePedido($pedido, $itens, $cliente, 'loja');
        $assunto = 'Novo Pedido #' . $pedido['numero'] . ' — ' . ($cliente['nome'] ?? '');
        $ok      = self::enviar(EMAIL_CONTATO, $assunto, $html, cc: self::copiaLoja());
        self::registrarLog('pedido_criado_loja', (int)($pedido['id'] ?? 0), EMAIL_CONTATO, $assunto, $ok);
        return $ok;
    }

    /**
     * Status do pedido alterado manualmente pelo admin — notifica o cliente.
     *
     * @param array  $pedido    Array com dados do pedido (numero, id…)
     * @param string $novoStatus Novo status (ex: 'enviado')
     * @param string $obs       Observação do admin (exibida no e-mail se não vazia)
     * @param array  $cliente   Array com nome, email
     */
    public static function statusAtualizado(array $pedido, string $novoStatus, string $obs, array $cliente): bool
    {
        if (empty($cliente['email'])) return false;
        $label   = \App\Models\Pedido::statusLabel($novoStatus);
        $assunto = 'Atualização do seu pedido ' . $pedido['numero'] . ' — ' . $label . ' — ' . APP_NAME;
        $html    = self::templateStatusAtualizado($pedido, $novoStatus, $obs, $cliente);
        $ok      = self::enviar($cliente['email'], $assunto, $html, cc: self::copiaLoja());
        self::registrarLog('status_atualizado', (int)($pedido['id'] ?? 0), $cliente['email'], $assunto, $ok);
        return $ok;
    }

    /** Pagamento aprovado — notifica o cliente */
    public static function pagamentoConfirmado(array $pedido, array $itens, array $cliente): bool
    {
        if (empty($cliente['email'])) return false;
        $html    = self::templatePagamentoConfirmado($pedido, $itens, $cliente);
        $assunto = 'Pagamento aprovado — Pedido #' . $pedido['numero'] . ' — ' . APP_NAME;
        $ok      = self::enviar($cliente['email'], $assunto, $html, cc: self::copiaLoja());
        self::registrarLog('pago_cliente', (int)($pedido['id'] ?? 0), $cliente['email'], $assunto, $ok);
        return $ok;
    }

    /**
     * Grava tentativa de envio em email_logs (não lança exceção).
     * Chamado logo após cada envio. Se o envio levou cópia, o destinatário é
     * gravado como "fulano@x (cc: contato@y)".
     */
    public static function registrarLog(
        string $tipo,
        int    $pedidoId,
        string $dest,
        string $assunto,
        bool   $ok,
        string $erro = ''
    ): void {
        try {
            Database::getInstance()->prepare(
                "INSERT INTO email_logs (tipo, pedido_id, destinatario, assunto, status, erro)
                 VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([
                $tipo,
                $pedidoId,
                mb_substr($dest . (self::$ultimaCopia !== '' ? ' (cc: ' . self::$ultimaCopia . ')' : ''), 0, 255),
                $assunto,
                $ok ? 'enviado' : 'falhou',
                mb_substr($erro !== '' ? $erro : self::$ultimoErro, 0, 1000) ?: null,
            ]);
        } catch (\Throwable $e) {
            error_log('[Mailer::registrarLog] ' . $e->getMessage());
        }
    }

    // ── WhatsApp admin via CallMeBot ─────────────────────────────────────────

    /**
     * Envia notificação WhatsApp ao admin via CallMeBot.
     * Silencioso em caso de falha — não bloqueia o fluxo principal.
     */
    public static function whatsappAdmin(string $mensagem): void
    {
        $phone  = defined('CALLMEBOT_PHONE')  ? CALLMEBOT_PHONE  : '';
        $apikey = defined('CALLMEBOT_APIKEY') ? CALLMEBOT_APIKEY : '';

        if ($phone === '' || $apikey === '') {
            return;
        }

        $url = 'https://api.callmebot.com/whatsapp.php'
             . '?phone='  . urlencode($phone)
             . '&text='   . urlencode($mensagem)
             . '&apikey=' . urlencode($apikey);

        $ctx = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'timeout' => 5,
                'ignore_errors' => true,
            ],
        ]);

        @file_get_contents($url, false, $ctx);
    }

    // ── Convite de administrador ─────────────────────────────────────────────

    /**
     * Envia convite de ativação de conta para um novo administrador.
     *
     * @param string $emailDestino  E-mail do convidado
     * @param string $nomeDestino   Nome do convidado
     * @param string $perfil        Perfil atribuído (ADMIN / SUPER_ADMIN)
     * @param string $linkAtivacao  URL completa com token de ativação
     * @param string $expiresAt     Data/hora de expiração (Y-m-d H:i:s)
     * @param string $criadoPor     Nome do administrador que enviou o convite
     */
    public static function conviteAdmin(
        string $emailDestino,
        string $nomeDestino,
        string $perfil,
        string $linkAtivacao,
        string $expiresAt,
        string $criadoPor
    ): bool {
        $assunto = 'Convite para acessar o painel administrativo — ' . APP_NAME;
        $html    = self::templateConviteAdmin(
            $nomeDestino, $perfil, $linkAtivacao, $expiresAt, $criadoPor
        );
        $ok = self::enviar($emailDestino, $assunto, $html);
        self::registrarLog('convite_admin', 0, $emailDestino, $assunto, $ok);
        return $ok;
    }

    // ── Templates privados ───────────────────────────────────────────────────

    private static function templateConviteAdmin(
        string $nome,
        string $perfil,
        string $link,
        string $expiresAt,
        string $criadoPor
    ): string {
        $h         = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $perfilLabel = $perfil === 'SUPER_ADMIN' ? 'Super Administrador' : 'Administrador';
        $expFormatado = date('d/m/Y \à\s H:i', strtotime($expiresAt));

        return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Convite — {$h(APP_NAME)}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f4;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;padding:30px 0;">
  <tr>
    <td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">

        <!-- Header -->
        <tr>
          <td style="background:#2C5F2E;padding:32px 40px;text-align:center;">
            <h1 style="margin:0;color:#ffffff;font-size:22px;font-weight:700;letter-spacing:1px;">{$h(APP_NAME)}</h1>
            <p style="margin:6px 0 0;color:#a8d5a2;font-size:13px;">Painel Administrativo</p>
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style="padding:40px 40px 20px;">
            <h2 style="margin:0 0 16px;color:#1a202c;font-size:18px;">Olá, {$h($nome)}!</h2>
            <p style="margin:0 0 16px;color:#4a5568;line-height:1.6;">
              Você foi convidado por <strong>{$h($criadoPor)}</strong> para acessar
              o painel administrativo do <strong>{$h(APP_NAME)}</strong>
              com o perfil de <strong>{$h($perfilLabel)}</strong>.
            </p>
            <p style="margin:0 0 24px;color:#4a5568;line-height:1.6;">
              Para ativar sua conta, você precisará:
            </p>
            <ol style="margin:0 0 24px;padding-left:20px;color:#4a5568;line-height:2;">
              <li>Criar sua senha pessoal segura</li>
              <li>Configurar a autenticação em dois fatores (2FA)</li>
              <li>Salvar seus códigos de recuperação</li>
            </ol>

            <!-- CTA Button -->
            <table cellpadding="0" cellspacing="0" style="margin:0 auto 28px;">
              <tr>
                <td style="background:#2C5F2E;border-radius:6px;padding:14px 32px;text-align:center;">
                  <a href="{$h($link)}" style="color:#ffffff;text-decoration:none;font-size:15px;font-weight:700;letter-spacing:0.5px;">
                    Ativar Minha Conta
                  </a>
                </td>
              </tr>
            </table>

            <!-- Expiration alert -->
            <div style="background:#fff8e1;border-left:4px solid #f59e0b;padding:14px 16px;border-radius:4px;margin-bottom:24px;">
              <p style="margin:0;color:#92400e;font-size:13px;line-height:1.5;">
                <strong>Atenção:</strong> Este link expira em <strong>{$h($expFormatado)}</strong>.<br>
                Caso o prazo expire, solicite um novo convite ao administrador.
              </p>
            </div>

            <!-- Security notice -->
            <div style="background:#f0f9f0;border:1px solid #c6f6d5;padding:14px 16px;border-radius:4px;margin-bottom:24px;">
              <p style="margin:0 0 8px;color:#276749;font-size:13px;font-weight:700;">Instruções de segurança:</p>
              <ul style="margin:0;padding-left:18px;color:#276749;font-size:12px;line-height:1.8;">
                <li>Nunca compartilhe este link com ninguém</li>
                <li>O link é de uso único e pessoal</li>
                <li>Escolha uma senha forte e única</li>
                <li>Guarde seus códigos de recuperação em local seguro</li>
                <li>Se não esperava este e-mail, ignore-o — nenhuma ação é necessária</li>
              </ul>
            </div>

            <p style="margin:0;color:#718096;font-size:12px;line-height:1.5;">
              Se o botão acima não funcionar, copie e cole este link no seu navegador:<br>
              <a href="{$h($link)}" style="color:#2C5F2E;word-break:break-all;font-size:11px;">{$h($link)}</a>
            </p>
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="background:#f7fafc;padding:20px 40px;border-top:1px solid #e2e8f0;text-align:center;">
            <p style="margin:0;color:#a0aec0;font-size:11px;">
              Este é um e-mail automático do sistema {$h(APP_NAME)}. Não responda a este e-mail.
            </p>
          </td>
        </tr>

      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;
    }

    private static function templatePedido(array $pedido, array $itens, array $cliente, string $tipo, string $checkoutUrl = ''): string
    {
        $h  = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $m  = fn(float  $v): string => 'R$&nbsp;' . number_format($v, 2, ',', '.');
        $dt = date('d/m/Y \à\s H:i', strtotime($pedido['criado_em']));

        $tituloBanner    = $tipo === 'loja' ? '📦 Novo Pedido Recebido'  : 'Pedido Recebido!';
        $subtituloBanner = $tipo === 'loja'
            ? 'Um novo pedido foi realizado no site.'
            : 'Obrigada pela sua compra, ' . $h($cliente['nome']) . '! Assim que o pagamento for confirmado, seu pedido entra em preparação.';

        $formaLabel  = $pedido['forma_pagamento'] === 'pendente'
            ? 'InfinitePay (PIX ou Cartão de Crédito)'
            : \App\Models\Pedido::pagamentoLabel($pedido['forma_pagamento']);
        $statusLabel = \App\Models\Pedido::statusLabel($pedido['status']);

        // Itens
        $itensHtml = '';
        foreach ($itens as $item) {
            $itensHtml .= '
            <tr>
                <td style="padding:12px 16px;border-bottom:1px solid #f0ebe0;color:#2A2218;font-size:14px;">' . $h((string)$item['nome_produto']) . '</td>
                <td style="padding:12px 16px;border-bottom:1px solid #f0ebe0;text-align:center;color:#5A4E40;font-size:14px;">' . (int)$item['quantidade'] . '</td>
                <td style="padding:12px 16px;border-bottom:1px solid #f0ebe0;text-align:right;color:#5A4E40;font-size:14px;">' . $m((float)$item['preco_unitario']) . '</td>
                <td style="padding:12px 16px;border-bottom:1px solid #f0ebe0;text-align:right;font-weight:bold;color:#2C5F2E;font-size:14px;">' . $m((float)$item['subtotal']) . '</td>
            </tr>';
        }

        $enderecoHtml = implode(', ', array_filter([
            $h($pedido['entrega_logradouro'] ?? ''),
            $h($pedido['entrega_numero']     ?? ''),
            $h($pedido['entrega_complemento'] ?? ''),
            $h($pedido['entrega_bairro']     ?? ''),
            $h($pedido['entrega_cidade']     ?? '') . ($pedido['entrega_estado'] ? '/' . $h($pedido['entrega_estado']) : ''),
            'CEP ' . $h($pedido['entrega_cep'] ?? ''),
        ]));

        $freteHtml   = (float)$pedido['frete'] > 0
            ? '<tr><td style="color:#5A4E40;padding:6px 0;">Frete</td><td style="text-align:right;color:#5A4E40;padding:6px 0;">' . $m((float)$pedido['frete']) . '</td></tr>'
            : '<tr><td style="color:#5A4E40;padding:6px 0;">Frete</td><td style="text-align:right;color:#2C5F2E;padding:6px 0;font-weight:bold;">A combinar</td></tr>';

        $descontoHtml = (float)$pedido['desconto'] > 0
            ? '<tr><td style="color:#5A4E40;padding:6px 0;">Desconto</td><td style="text-align:right;color:#c0392b;padding:6px 0;">&ndash;&nbsp;' . $m((float)$pedido['desconto']) . '</td></tr>'
            : '';

        $ctaPagamentoHtml = '';
        if ($tipo === 'cliente' && $checkoutUrl !== '') {
            $urlEsc = htmlspecialchars($checkoutUrl, ENT_QUOTES, 'UTF-8');
            $ctaPagamentoHtml = '
  <!-- CTA Link de Pagamento -->
  <tr>
    <td style="padding:24px 40px 0;text-align:center;">
      <table cellpadding="0" cellspacing="0" style="margin:0 auto 14px;">
        <tr>
          <td style="background:#2C5F2E;border-radius:8px;padding:16px 36px;">
            <a href="' . $urlEsc . '" style="color:#EDE3CE;text-decoration:none;font-size:16px;font-weight:bold;letter-spacing:0.5px;">
              💳&nbsp; Finalizar Pagamento
            </a>
          </td>
        </tr>
      </table>
      <p style="margin:0;font-size:11px;color:#8A7A6A;line-height:1.6;">
        Se o botão não funcionar, copie e cole este link no navegador:<br>
        <a href="' . $urlEsc . '" style="color:#2C5F2E;word-break:break-all;font-size:10px;">' . $urlEsc . '</a>
      </p>
    </td>
  </tr>';
        }

        return '<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Pedido #' . $h($pedido['numero']) . ' &mdash; ' . APP_NAME . '</title>
</head>
<body style="margin:0;padding:0;background:#F5EFE3;font-family:Lato,Arial,sans-serif;color:#2A2218;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F5EFE3;padding:32px 16px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FDFAF4;border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(107,78,55,.12);">

  <!-- Header -->
  <tr>
    <td style="background:linear-gradient(135deg,#2C5F2E 0%,#5D7A3A 100%);padding:36px 40px;text-align:center;">
      <p style="margin:0 0 8px;font-size:28px;font-weight:bold;color:#EDE3CE;letter-spacing:1px;">' . APP_NAME . '</p>
      <p style="margin:0;font-size:12px;color:#B5C99A;letter-spacing:2px;text-transform:uppercase;">Natureza em cada detalhe</p>
    </td>
  </tr>

  <!-- Banner -->
  <tr>
    <td style="background:#EDE3CE;padding:28px 40px;text-align:center;border-bottom:2px solid #D0BA9A;">
      <h1 style="margin:0 0 8px;font-size:24px;color:#2C5F2E;">' . $tituloBanner . '</h1>
      <p style="margin:0;color:#5A4E40;font-size:14px;line-height:1.5;">' . $subtituloBanner . '</p>
    </td>
  </tr>

  <!-- Resumo (número + data) -->
  <tr>
    <td style="padding:28px 40px 0;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td style="padding:0 8px 0 0;">
            <div style="background:#F5EFE3;border-radius:8px;padding:16px;text-align:center;">
              <p style="margin:0 0 4px;font-size:11px;color:#8A7A6A;text-transform:uppercase;letter-spacing:1px;">Número do Pedido</p>
              <p style="margin:0;font-size:18px;font-weight:bold;color:#2C5F2E;letter-spacing:1px;">' . $h($pedido['numero']) . '</p>
            </div>
          </td>
          <td style="padding:0 0 0 8px;">
            <div style="background:#F5EFE3;border-radius:8px;padding:16px;text-align:center;">
              <p style="margin:0 0 4px;font-size:11px;color:#8A7A6A;text-transform:uppercase;letter-spacing:1px;">Data e Hora</p>
              <p style="margin:0;font-size:13px;font-weight:bold;color:#2A2218;">' . $dt . '</p>
            </div>
          </td>
        </tr>
      </table>
    </td>
  </tr>

  <!-- Dados do cliente -->
  <tr>
    <td style="padding:24px 40px 0;">
      <h2 style="margin:0 0 14px;font-size:15px;color:#2C5F2E;border-bottom:2px solid #B5C99A;padding-bottom:8px;">👤 Dados do Cliente</h2>
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td width="50%" style="padding:4px 8px 4px 0;color:#5A4E40;font-size:13px;"><strong>Nome:</strong> ' . $h($cliente['nome']) . '</td>
          <td width="50%" style="padding:4px 0;color:#5A4E40;font-size:13px;"><strong>E-mail:</strong> ' . $h($cliente['email']) . '</td>
        </tr>
        <tr>
          <td style="padding:4px 8px 4px 0;color:#5A4E40;font-size:13px;"><strong>CPF:</strong> ' . $h($cliente['cpf'] ?? '') . '</td>
          <td style="padding:4px 0;color:#5A4E40;font-size:13px;"><strong>Telefone:</strong> ' . $h($cliente['telefone'] ?? '—') . '</td>
        </tr>
      </table>
    </td>
  </tr>

  <!-- Endereço de entrega -->
  <tr>
    <td style="padding:20px 40px 0;">
      <h2 style="margin:0 0 10px;font-size:15px;color:#2C5F2E;border-bottom:2px solid #B5C99A;padding-bottom:8px;">📍 Endereço de Entrega</h2>
      <p style="margin:0;color:#5A4E40;font-size:13px;line-height:1.6;">' . $enderecoHtml . '</p>
    </td>
  </tr>

  <!-- Forma de pagamento -->
  <tr>
    <td style="padding:20px 40px 0;">
      <h2 style="margin:0 0 10px;font-size:15px;color:#2C5F2E;border-bottom:2px solid #B5C99A;padding-bottom:8px;">💳 Pagamento</h2>
      <p style="margin:0;color:#5A4E40;font-size:13px;">
        <strong>' . $formaLabel . '</strong>
        &nbsp;&middot;&nbsp;
        Status: <strong style="color:#2C5F2E;">' . $statusLabel . '</strong>
      </p>
    </td>
  </tr>
' . $ctaPagamentoHtml . '

  <!-- Itens do pedido -->
  <tr>
    <td style="padding:20px 40px 0;">
      <h2 style="margin:0 0 14px;font-size:15px;color:#2C5F2E;border-bottom:2px solid #B5C99A;padding-bottom:8px;">🛒 Produtos</h2>
      <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #D0BA9A;border-radius:8px;overflow:hidden;">
        <tr style="background:#EDE3CE;">
          <th style="padding:10px 16px;text-align:left;font-size:12px;color:#5A4E40;">Produto</th>
          <th style="padding:10px 16px;text-align:center;font-size:12px;color:#5A4E40;">Qtd</th>
          <th style="padding:10px 16px;text-align:right;font-size:12px;color:#5A4E40;">Unit.</th>
          <th style="padding:10px 16px;text-align:right;font-size:12px;color:#5A4E40;">Subtotal</th>
        </tr>
        ' . $itensHtml . '
      </table>
    </td>
  </tr>

  <!-- Totais -->
  <tr>
    <td style="padding:20px 40px 32px;">
      <table cellpadding="0" cellspacing="0" style="margin-left:auto;width:260px;">
        <tr>
          <td style="color:#5A4E40;padding:5px 0;font-size:13px;">Subtotal</td>
          <td style="text-align:right;color:#5A4E40;padding:5px 0;font-size:13px;">' . $m((float)$pedido['subtotal']) . '</td>
        </tr>
        ' . $freteHtml . '
        ' . $descontoHtml . '
        <tr>
          <td colspan="2" style="border-top:2px solid #D0BA9A;padding-top:8px;"></td>
        </tr>
        <tr>
          <td style="font-size:17px;font-weight:bold;color:#2A2218;padding:3px 0;">Total</td>
          <td style="text-align:right;font-size:19px;font-weight:bold;color:#2C5F2E;padding:3px 0;">' . $m((float)$pedido['total']) . '</td>
        </tr>
      </table>
    </td>
  </tr>

  <!-- Footer -->
  <tr>
    <td style="background:#2C5F2E;padding:24px 40px;text-align:center;">
      <p style="margin:0 0 6px;color:#B5C99A;font-size:13px;">' . APP_NAME . ' &mdash; Natureza em cada detalhe</p>
      <p style="margin:0;color:#7D9B59;font-size:12px;">
        <a href="mailto:' . EMAIL_CONTATO . '" style="color:#7D9B59;">' . EMAIL_CONTATO . '</a>
        &nbsp;&middot;&nbsp;
        <a href="' . APP_URL . '" style="color:#7D9B59;">' . APP_URL . '</a>
      </p>
    </td>
  </tr>

</table>
</td></tr>
</table>
</body>
</html>';
    }

    private static function templateStatusAtualizado(array $pedido, string $novoStatus, string $obs, array $cliente): string
    {
        $h     = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $label = \App\Models\Pedido::statusLabel($novoStatus);

        // Mapa de ícone/mensagem por status — sem informações técnicas internas
        [$icone, $mensagem] = match($novoStatus) {
            'separando' => ['📦', 'Seu pedido está sendo separado e embalado com cuidado.'],
            'enviado'   => ['🚚', 'Seu pedido foi despachado! Fique de olho no código de rastreamento que envolveremos em breve.'],
            'entregue'  => ['✅', 'Seu pedido foi entregue. Esperamos que você adore os produtos!'],
            'cancelado' => ['❌', 'Seu pedido foi cancelado. Em caso de dúvidas, entre em contato conosco.'],
            'pago'      => ['💚', 'Seu pagamento foi confirmado e o pedido está em processamento.'],
            default     => ['📋', 'O status do seu pedido foi atualizado.'],
        };

        $obsHtml = '';
        if ($obs !== '') {
            $obsHtml = '
  <!-- Observação do admin -->
  <tr>
    <td style="padding:0 40px 24px;">
      <div style="background:#EDE3CE;border-left:4px solid #2C5F2E;border-radius:0 8px 8px 0;padding:16px 20px;">
        <p style="margin:0 0 4px;font-size:12px;color:#8A7A6A;text-transform:uppercase;letter-spacing:1px;">Observação</p>
        <p style="margin:0;color:#2A2218;font-size:14px;line-height:1.6;">' . $h($obs) . '</p>
      </div>
    </td>
  </tr>';
        }

        return '<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Atualização do Pedido #' . $h($pedido['numero']) . ' &mdash; ' . APP_NAME . '</title>
</head>
<body style="margin:0;padding:0;background:#F5EFE3;font-family:Lato,Arial,sans-serif;color:#2A2218;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F5EFE3;padding:32px 16px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FDFAF4;border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(107,78,55,.12);">

  <!-- Header -->
  <tr>
    <td style="background:linear-gradient(135deg,#2C5F2E 0%,#5D7A3A 100%);padding:36px 40px;text-align:center;">
      <p style="margin:0 0 8px;font-size:28px;font-weight:bold;color:#EDE3CE;letter-spacing:1px;">' . APP_NAME . '</p>
      <p style="margin:0;font-size:12px;color:#B5C99A;letter-spacing:2px;text-transform:uppercase;">Natureza em cada detalhe</p>
    </td>
  </tr>

  <!-- Banner: novo status -->
  <tr>
    <td style="background:#EDE3CE;padding:32px 40px;text-align:center;border-bottom:2px solid #D0BA9A;">
      <p style="font-size:48px;margin:0 0 12px;line-height:1;">' . $icone . '</p>
      <h1 style="margin:0 0 10px;font-size:22px;color:#2C5F2E;font-weight:bold;">' . $h($label) . '</h1>
      <p style="margin:0;color:#5A4E40;font-size:14px;line-height:1.6;">Olá, ' . $h($cliente['nome']) . '! ' . $mensagem . '</p>
    </td>
  </tr>

  <!-- Número do pedido -->
  <tr>
    <td style="padding:28px 40px 24px;">
      <div style="background:#F5EFE3;border-radius:8px;padding:16px;text-align:center;max-width:240px;margin:0 auto;">
        <p style="margin:0 0 4px;font-size:11px;color:#8A7A6A;text-transform:uppercase;letter-spacing:1px;">Número do Pedido</p>
        <p style="margin:0;font-size:20px;font-weight:bold;color:#2C5F2E;letter-spacing:1px;">' . $h($pedido['numero']) . '</p>
      </div>
    </td>
  </tr>
' . $obsHtml . '

  <!-- Suporte -->
  <tr>
    <td style="padding:0 40px 32px;text-align:center;">
      <p style="margin:0;color:#5A4E40;font-size:13px;line-height:1.7;">
        Dúvidas? Fale conosco pelo WhatsApp ou por<br>
        <a href="mailto:' . EMAIL_CONTATO . '" style="color:#2C5F2E;font-weight:bold;">' . EMAIL_CONTATO . '</a>
      </p>
    </td>
  </tr>

  <!-- Footer -->
  <tr>
    <td style="background:#2C5F2E;padding:24px 40px;text-align:center;">
      <p style="margin:0 0 6px;color:#B5C99A;font-size:13px;">' . APP_NAME . ' &mdash; Natureza em cada detalhe</p>
      <p style="margin:0;color:#7D9B59;font-size:12px;">
        <a href="mailto:' . EMAIL_CONTATO . '" style="color:#7D9B59;">' . EMAIL_CONTATO . '</a>
        &nbsp;&middot;&nbsp;
        <a href="' . APP_URL . '" style="color:#7D9B59;">' . APP_URL . '</a>
      </p>
      <p style="margin:8px 0 0;color:#5A8040;font-size:11px;">Você recebeu este e-mail porque realizou uma compra na Iraná Natural.</p>
    </td>
  </tr>

</table>
</td></tr>
</table>
</body>
</html>';
    }

    private static function templatePagamentoConfirmado(array $pedido, array $itens, array $cliente): string
    {
        $h  = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $m  = fn(float  $v): string => 'R$&nbsp;' . number_format($v, 2, ',', '.');
        $dt = date('d/m/Y \à\s H:i', strtotime($pedido['criado_em']));

        $formaLabel = \App\Models\Pedido::pagamentoLabel($pedido['forma_pagamento']);

        $itensHtml = '';
        foreach ($itens as $item) {
            $itensHtml .= '
            <tr>
                <td style="padding:10px 16px;border-bottom:1px solid #f0ebe0;color:#2A2218;font-size:14px;">' . $h((string)$item['nome_produto']) . '</td>
                <td style="padding:10px 16px;border-bottom:1px solid #f0ebe0;text-align:center;color:#5A4E40;font-size:14px;">' . (int)$item['quantidade'] . '</td>
                <td style="padding:10px 16px;border-bottom:1px solid #f0ebe0;text-align:right;font-weight:bold;color:#2C5F2E;font-size:14px;">' . $m((float)$item['subtotal']) . '</td>
            </tr>';
        }

        $freteHtml = (float)$pedido['frete'] > 0
            ? '<tr><td style="color:#5A4E40;padding:5px 0;font-size:13px;">Frete</td><td style="text-align:right;color:#5A4E40;padding:5px 0;font-size:13px;">' . $m((float)$pedido['frete']) . '</td></tr>'
            : '';

        $descontoHtml = (float)$pedido['desconto'] > 0
            ? '<tr><td style="color:#5A4E40;padding:5px 0;font-size:13px;">Desconto</td><td style="text-align:right;color:#c0392b;padding:5px 0;font-size:13px;">&ndash;&nbsp;' . $m((float)$pedido['desconto']) . '</td></tr>'
            : '';

        $transportadoraInfo = '';
        if (!empty($pedido['transportadora']) && !empty($pedido['prazo_entrega'])) {
            $transportadoraInfo = '<p style="margin:8px 0 0;font-size:13px;color:#5A4E40;">Transportadora: <strong>' . $h($pedido['transportadora']) . '</strong> &middot; Prazo: <strong>' . $h($pedido['prazo_entrega']) . '</strong></p>';
        }

        return '<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Pagamento Aprovado &mdash; Pedido #' . $h($pedido['numero']) . '</title>
</head>
<body style="margin:0;padding:0;background:#F5EFE3;font-family:Lato,Arial,sans-serif;color:#2A2218;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F5EFE3;padding:32px 16px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FDFAF4;border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(107,78,55,.12);">

  <!-- Header -->
  <tr>
    <td style="background:linear-gradient(135deg,#2C5F2E 0%,#5D7A3A 100%);padding:36px 40px;text-align:center;">
      <p style="margin:0 0 8px;font-size:28px;font-weight:bold;color:#EDE3CE;letter-spacing:1px;">' . APP_NAME . '</p>
      <p style="margin:0;font-size:12px;color:#B5C99A;letter-spacing:2px;text-transform:uppercase;">Natureza em cada detalhe</p>
    </td>
  </tr>

  <!-- Banner: Aprovado -->
  <tr>
    <td style="background:#2C5F2E;padding:32px 40px;text-align:center;">
      <p style="font-size:48px;margin:0 0 12px;line-height:1;">&#x2705;</p>
      <h1 style="margin:0 0 10px;font-size:26px;color:#EDE3CE;font-weight:bold;">Pagamento Aprovado!</h1>
      <p style="margin:0;color:#B5C99A;font-size:15px;line-height:1.5;">
        Olá, ' . $h($cliente['nome']) . '! Seu pagamento foi confirmado e<br>seu pedido já está sendo preparado com carinho.
      </p>
    </td>
  </tr>

  <!-- Info boxes: Pedido | Pagamento | Data -->
  <tr>
    <td style="padding:28px 40px 0;">
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td width="33%" style="padding:0 6px 0 0;text-align:center;">
            <div style="background:#F5EFE3;border-radius:8px;padding:14px 8px;">
              <p style="margin:0 0 4px;font-size:10px;color:#8A7A6A;text-transform:uppercase;letter-spacing:1px;">Pedido</p>
              <p style="margin:0;font-size:14px;font-weight:bold;color:#2C5F2E;">' . $h($pedido['numero']) . '</p>
            </div>
          </td>
          <td width="33%" style="padding:0 3px;text-align:center;">
            <div style="background:#F5EFE3;border-radius:8px;padding:14px 8px;">
              <p style="margin:0 0 4px;font-size:10px;color:#8A7A6A;text-transform:uppercase;letter-spacing:1px;">Forma</p>
              <p style="margin:0;font-size:13px;font-weight:bold;color:#2A2218;">' . $formaLabel . '</p>
            </div>
          </td>
          <td width="33%" style="padding:0 0 0 6px;text-align:center;">
            <div style="background:#F5EFE3;border-radius:8px;padding:14px 8px;">
              <p style="margin:0 0 4px;font-size:10px;color:#8A7A6A;text-transform:uppercase;letter-spacing:1px;">Data</p>
              <p style="margin:0;font-size:12px;font-weight:bold;color:#2A2218;">' . $dt . '</p>
            </div>
          </td>
        </tr>
      </table>
    </td>
  </tr>

  <!-- Próximos passos -->
  <tr>
    <td style="padding:24px 40px 0;">
      <h2 style="margin:0 0 16px;font-size:15px;color:#2C5F2E;border-bottom:2px solid #B5C99A;padding-bottom:8px;">📋 Próximos Passos</h2>
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td style="padding:0 12px 12px 0;vertical-align:top;width:28px;font-size:22px;line-height:1.3;">🧴</td>
          <td style="padding:0 0 12px;vertical-align:top;">
            <p style="margin:0 0 3px;font-size:14px;font-weight:bold;color:#2A2218;">Preparação artesanal</p>
            <p style="margin:0;font-size:13px;color:#5A4E40;line-height:1.5;">Seu pedido está na fila de produção. Cuidamos de cada detalhe para entregar a melhor qualidade.</p>
          </td>
        </tr>
        <tr>
          <td style="padding:0 12px 12px 0;vertical-align:top;font-size:22px;line-height:1.3;">📦</td>
          <td style="padding:0 0 12px;vertical-align:top;">
            <p style="margin:0 0 3px;font-size:14px;font-weight:bold;color:#2A2218;">Envio</p>
            <p style="margin:0;font-size:13px;color:#5A4E40;line-height:1.5;">Quando seu pedido for despachado, você receberá o código de rastreamento.</p>
            ' . $transportadoraInfo . '
          </td>
        </tr>
        <tr>
          <td style="padding:0 12px 0 0;vertical-align:top;font-size:22px;line-height:1.3;">💬</td>
          <td style="padding:0;vertical-align:top;">
            <p style="margin:0 0 3px;font-size:14px;font-weight:bold;color:#2A2218;">Dúvidas?</p>
            <p style="margin:0;font-size:13px;color:#5A4E40;line-height:1.5;">Fale conosco pelo WhatsApp ou pelo e-mail <a href="mailto:' . EMAIL_CONTATO . '" style="color:#2C5F2E;">' . EMAIL_CONTATO . '</a>.</p>
          </td>
        </tr>
      </table>
    </td>
  </tr>

  <!-- Produtos -->
  <tr>
    <td style="padding:20px 40px 0;">
      <h2 style="margin:0 0 14px;font-size:15px;color:#2C5F2E;border-bottom:2px solid #B5C99A;padding-bottom:8px;">🛒 Resumo do Pedido</h2>
      <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #D0BA9A;border-radius:8px;overflow:hidden;">
        <tr style="background:#EDE3CE;">
          <th style="padding:10px 16px;text-align:left;font-size:12px;color:#5A4E40;">Produto</th>
          <th style="padding:10px 16px;text-align:center;font-size:12px;color:#5A4E40;">Qtd</th>
          <th style="padding:10px 16px;text-align:right;font-size:12px;color:#5A4E40;">Total</th>
        </tr>
        ' . $itensHtml . '
      </table>
    </td>
  </tr>

  <!-- Totais -->
  <tr>
    <td style="padding:16px 40px 32px;">
      <table cellpadding="0" cellspacing="0" style="margin-left:auto;width:240px;">
        <tr>
          <td style="color:#5A4E40;padding:5px 0;font-size:13px;">Subtotal</td>
          <td style="text-align:right;color:#5A4E40;padding:5px 0;font-size:13px;">' . $m((float)$pedido['subtotal']) . '</td>
        </tr>
        ' . $freteHtml . '
        ' . $descontoHtml . '
        <tr>
          <td colspan="2" style="border-top:2px solid #D0BA9A;padding-top:8px;"></td>
        </tr>
        <tr>
          <td style="font-size:17px;font-weight:bold;color:#2A2218;padding:3px 0;">Total Pago</td>
          <td style="text-align:right;font-size:19px;font-weight:bold;color:#2C5F2E;padding:3px 0;">' . $m((float)$pedido['total']) . '</td>
        </tr>
      </table>
    </td>
  </tr>

  <!-- Footer -->
  <tr>
    <td style="background:#2C5F2E;padding:24px 40px;text-align:center;">
      <p style="margin:0 0 6px;color:#B5C99A;font-size:13px;">' . APP_NAME . ' &mdash; Natureza em cada detalhe</p>
      <p style="margin:0;color:#7D9B59;font-size:12px;">
        <a href="mailto:' . EMAIL_CONTATO . '" style="color:#7D9B59;">' . EMAIL_CONTATO . '</a>
        &nbsp;&middot;&nbsp;
        <a href="' . APP_URL . '" style="color:#7D9B59;">' . APP_URL . '</a>
      </p>
      <p style="margin:8px 0 0;color:#5A8040;font-size:11px;">Você recebeu este e-mail porque realizou uma compra na Iraná Natural.</p>
    </td>
  </tr>

</table>
</td></tr>
</table>
</body>
</html>';
    }
}
