<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Cliente SMTP mínimo, sem dependências (PHP 8 puro + ext-openssl).
 *
 * Escopo deliberadamente restrito ao que o site precisa:
 *   - 1 destinatário principal + cópias (Cc) opcionais, corpo HTML ou texto, UTF-8
 *   - conexão SSL implícita (465) ou STARTTLS (587); "none" só para testes locais
 *   - AUTH PLAIN ou LOGIN, conforme o servidor anunciar no EHLO
 *   - certificado do servidor SEMPRE verificado (sem opção de desligar)
 *
 * Erros lançam SmtpException com a resposta do servidor. A senha nunca entra
 * em mensagem de erro nem em log.
 */
class SmtpClient
{
    /** @var resource|null */
    private $socket = null;

    /** @var array<string,string> extensões anunciadas no EHLO (chave em maiúsculas) */
    private array $extensoes = [];

    public function __construct(
        private string $host,
        private int    $port,
        private string $encryption,   // ssl | tls | none
        private string $username,
        private string $password,
        private int    $timeout = 15,
        private string $heloHost = 'localhost'
    ) {
        $this->encryption = strtolower($this->encryption);
        if (!in_array($this->encryption, ['ssl', 'tls', 'none'], true)) {
            throw new SmtpException('MAIL_ENCRYPTION inválido (use ssl, tls ou none).');
        }
    }

    /**
     * Envia uma mensagem já montada (cabeçalhos + corpo, linhas em CRLF).
     *
     * O destinatário principal é obrigatório: se o servidor o recusar, lança
     * SmtpException. Uma cópia recusada NÃO impede a entrega ao principal; ela
     * volta na lista de retorno para o chamador registrar.
     *
     * @param string   $envelopeFrom endereço usado no MAIL FROM (Return-Path)
     * @param string   $rcpt         destinatário principal (RCPT TO)
     * @param string   $mensagem     mensagem RFC 5322 completa (o cabeçalho Cc, se houver, já vem nela)
     * @param string[] $copias       endereços em cópia (um RCPT TO extra para cada)
     * @return string[] cópias recusadas pelo servidor (vazio = todas aceitas)
     */
    public function enviar(string $envelopeFrom, string $rcpt, string $mensagem, array $copias = []): array
    {
        $recusadas = [];
        try {
            $this->conectar();
            $this->autenticar();

            $this->comando('MAIL FROM:<' . $envelopeFrom . '>', [250]);
            $this->comando('RCPT TO:<' . $rcpt . '>', [250, 251]);
            foreach ($copias as $copia) {
                try {
                    $this->comando('RCPT TO:<' . $copia . '>', [250, 251]);
                } catch (SmtpException $e) {
                    $recusadas[] = $copia . ' (' . $e->getMessage() . ')';
                }
            }
            $this->comando('DATA', [354]);

            // Dot-stuffing (RFC 5321 §4.5.2) e terminador
            $dados = preg_replace('/^\./m', '..', $mensagem);
            if (!str_ends_with($dados, "\r\n")) {
                $dados .= "\r\n";
            }
            $this->escrever($dados . ".\r\n");
            $this->esperar([250]);

            try {
                $this->comando('QUIT', [221], false);
            } catch (SmtpException) {
                // mensagem já aceita (250); falha no QUIT é irrelevante
            }
        } finally {
            $this->fechar();
        }
        return $recusadas;
    }

    // ── Conexão ──────────────────────────────────────────────────────────────

    private function conectar(): void
    {
        $contexto = stream_context_create(['ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'peer_name'         => $this->host,
            'SNI_enabled'       => true,
            'allow_self_signed' => false,
        ]]);

        $esquema = $this->encryption === 'ssl' ? 'ssl' : 'tcp';
        $errno   = 0;
        $errstr  = '';
        $socket  = @stream_socket_client(
            "{$esquema}://{$this->host}:{$this->port}",
            $errno,
            $errstr,
            $this->timeout,
            STREAM_CLIENT_CONNECT,
            $contexto
        );
        if ($socket === false) {
            $motivo = $errno === 0 && $this->encryption === 'ssl'
                ? 'falha no TLS: certificado inválido ou MAIL_HOST diferente do nome no certificado'
                : "{$errno} {$errstr}";
            throw new SmtpException("Falha ao conectar em {$this->host}:{$this->port} ({$motivo})");
        }
        $this->socket = $socket;
        stream_set_timeout($this->socket, $this->timeout);

        $this->esperar([220]);
        $this->ehlo();

        if ($this->encryption === 'tls') {
            if (!isset($this->extensoes['STARTTLS'])) {
                throw new SmtpException('O servidor não oferece STARTTLS.');
            }
            $this->comando('STARTTLS', [220]);
            $metodo = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $metodo |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            if (@stream_socket_enable_crypto($this->socket, true, $metodo) !== true) {
                throw new SmtpException('Falha ao negociar TLS (STARTTLS). Verifique se MAIL_HOST corresponde ao certificado do servidor.');
            }
            $this->ehlo(); // RFC 3207: capacidades devem ser relidas após o TLS
        }
    }

    private function ehlo(): void
    {
        $resposta = $this->comando('EHLO ' . $this->heloHost, [250]);
        $this->extensoes = [];
        foreach (array_slice(explode("\n", $resposta), 1) as $linha) {
            $linha = trim(substr($linha, 4));
            if ($linha === '') continue;
            $partes = explode(' ', $linha, 2);
            $this->extensoes[strtoupper($partes[0])] = strtoupper($partes[1] ?? '');
        }
    }

    private function autenticar(): void
    {
        if ($this->username === '') {
            return; // servidor sem autenticação (apenas testes locais)
        }
        $mecanismos = explode(' ', $this->extensoes['AUTH'] ?? '');

        if (in_array('PLAIN', $mecanismos, true)) {
            $this->comando(
                'AUTH PLAIN ' . base64_encode("\0{$this->username}\0{$this->password}"),
                [235],
                true,
                'AUTH PLAIN ***'
            );
            return;
        }
        if (in_array('LOGIN', $mecanismos, true)) {
            $this->comando('AUTH LOGIN', [334]);
            $this->comando(base64_encode($this->username), [334], true, 'AUTH LOGIN (usuário)');
            $this->comando(base64_encode($this->password), [235], true, 'AUTH LOGIN (senha)');
            return;
        }
        throw new SmtpException('O servidor não oferece AUTH PLAIN nem LOGIN.');
    }

    private function fechar(): void
    {
        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }
        $this->socket = null;
    }

    // ── Protocolo ────────────────────────────────────────────────────────────

    /**
     * Envia um comando e valida o código da resposta.
     * $rotulo substitui o comando nas mensagens de erro (para não vazar credenciais).
     */
    private function comando(string $cmd, array $codigos, bool $estrito = true, ?string $rotulo = null): string
    {
        $this->escrever($cmd . "\r\n");
        try {
            return $this->esperar($codigos);
        } catch (SmtpException $e) {
            if (!$estrito) return '';
            $nome = $rotulo ?? strtok($cmd, ' ');
            throw new SmtpException("{$nome}: " . $e->getMessage());
        }
    }

    private function escrever(string $dados): void
    {
        $total = strlen($dados);
        $enviado = 0;
        while ($enviado < $total) {
            $n = @fwrite($this->socket, substr($dados, $enviado));
            if ($n === false || $n === 0) {
                throw new SmtpException('Conexão interrompida ao enviar dados.');
            }
            $enviado += $n;
        }
    }

    /** Lê uma resposta (possivelmente multilinha) e confere o código. */
    private function esperar(array $codigos): string
    {
        $resposta = '';
        while (true) {
            $linha = fgets($this->socket, 1024);
            if ($linha === false) {
                $meta = stream_get_meta_data($this->socket);
                throw new SmtpException(!empty($meta['timed_out'])
                    ? 'Tempo esgotado aguardando o servidor.'
                    : 'Conexão encerrada pelo servidor.');
            }
            $resposta .= $linha;
            // "250-..." continua; "250 ..." encerra
            if (strlen($linha) < 4 || $linha[3] !== '-') {
                break;
            }
        }
        $codigo = (int) substr($resposta, 0, 3);
        if (!in_array($codigo, $codigos, true)) {
            throw new SmtpException(trim($resposta));
        }
        return rtrim($resposta);
    }
}
