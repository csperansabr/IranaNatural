<?php
declare(strict_types=1);

/**
 * Teste de envio com a configuração de e-mail do .env (MAIL_*).
 *
 * Uso (somente CLI):  php scripts/dev/testar-smtp.php destino@exemplo.com
 * Mostra driver, host, porta e criptografia (nunca a senha) e o erro do servidor, se houver.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/bootstrap/app.php';

use App\Core\Mailer;

$destino = $argv[1] ?? '';
if (!filter_var($destino, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: php scripts/dev/testar-smtp.php destino@exemplo.com\n");
    exit(2);
}

echo 'Driver:      ' . MAIL_DRIVER . PHP_EOL;
echo 'Servidor:    ' . (MAIL_HOST ?: '(vazio)') . ':' . MAIL_PORT . ' (' . MAIL_ENCRYPTION . ')' . PHP_EOL;
echo 'Usuário:     ' . (MAIL_USERNAME ?: '(sem autenticação)') . PHP_EOL;
echo 'Remetente:   ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_ADDRESS . '>' . PHP_EOL;
echo 'Fallback:    ' . (MAIL_FALLBACK_MAIL ? 'mail() se o SMTP falhar' : 'desligado') . PHP_EOL;
echo 'Destino:     ' . $destino . PHP_EOL . PHP_EOL;

$assunto = 'Teste de envio — ' . APP_NAME . ' — ' . date('d/m/Y H:i:s');
$html    = '<p>Teste de envio SMTP do site <strong>' . htmlspecialchars(APP_NAME) . '</strong>.</p>'
         . '<p>Acentuação: ação, Iraná, coração. Se você recebeu este e-mail, a configuração está correta.</p>';

$ok = Mailer::enviar($destino, $assunto, $html);
Mailer::registrarLog('teste_smtp', 0, $destino, $assunto, $ok);

echo $ok ? "OK: mensagem aceita pelo servidor.\n" : 'FALHOU: ' . Mailer::ultimoErro() . PHP_EOL;
if ($ok && Mailer::ultimoErro() !== '') {
    echo 'Aviso: ' . Mailer::ultimoErro() . PHP_EOL;
}
exit($ok ? 0 : 1);
