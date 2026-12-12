<?php
declare(strict_types=1);

namespace App\Core;

/** Falha de envio SMTP. A mensagem nunca contém a senha. */
class SmtpException extends \RuntimeException
{
}
