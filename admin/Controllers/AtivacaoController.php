<?php
namespace Admin\Controllers;

use App\Core\Crypto;
use App\Core\RateLimit;
use App\Core\Session;
use App\Core\Totp;
use App\Models\Administrador;
use App\Models\AdminAuditLog;
use App\Models\AdminInvitation;

/**
 * Wizard público de ativação de conta para novos administradores.
 *
 * Fluxo em 4 etapas — completamente públicas (sem sessão admin):
 *   GET  /admin/ativar-conta?token=TOKEN → valida token → Etapa 1
 *   POST /admin/ativar-conta/senha       → salva senha   → Etapa 2
 *   POST /admin/ativar-conta/2fa         → valida TOTP   → Etapa 3
 *   GET  /admin/ativar-conta/codigos     → mostra codes  → Etapa 4
 *   POST /admin/ativar-conta/confirmar   → grava DB      → concluído
 *
 * Estado do wizard armazenado na sessão PHP (server-side):
 *   _ativ_token       string token raw (validado)
 *   _ativ_admin_id    int
 *   _ativ_step        int 1-4
 *   _ativ_senha_hash  string bcrypt do password escolhido
 *   _ativ_totp_raw    string segredo TOTP em texto puro (antes de encriptar)
 *   _ativ_codigos     array [hash1, hash2, ...] hashes bcrypt
 *   _ativ_codigos_txt array [codigo1, ...] texto claro (exibido uma vez)
 *
 * Segurança:
 *   - Rate limiting: 10 tentativas/15 min por IP na validação do token
 *   - Rate limiting: 5 tentativas/15 min por IP na validação TOTP
 *   - CSRF em todos os formulários POST
 *   - Token expirado/revogado/usado → mensagem genérica (sem enumeração)
 *   - Não há estado intermediário no DB — tudo gravado atomicamente no passo 4
 *   - Sessão regenerada em cada transição de etapa
 */
class AtivacaoController extends AdminController
{
    private const SESSION_PREFIX = '_ativ_';
    private const SESS_TOKEN     = '_ativ_token';
    private const SESS_ADMIN_ID  = '_ativ_admin_id';
    private const SESS_STEP      = '_ativ_step';
    private const SESS_SENHA     = '_ativ_senha_hash';
    private const SESS_TOTP_RAW  = '_ativ_totp_raw';
    private const SESS_CODIGOS   = '_ativ_codigos';
    private const SESS_CODIGOS_T = '_ativ_codigos_txt';

    private const POLITICA_SENHA_MIN      = 12;
    private const POLITICA_SENHA_COMUNS   = [
        'password12345', '12345678901234', 'Senha123456!', 'Admin@123456',
        'Passw0rd!234', 'Password123!', 'Qwerty12345!', 'Welcome@12345',
        'Admin123456!', 'Iloveyou1234!', 'Summer2024!@', 'Monkey123456!',
    ];

    private Administrador   $adminModel;
    private AdminInvitation $invitationModel;
    private AdminAuditLog   $auditLog;

    public function __construct()
    {
        $this->adminModel      = new Administrador();
        $this->invitationModel = new AdminInvitation();
        $this->auditLog        = new AdminAuditLog();
    }

    // ── Etapa 0: Validar token e iniciar wizard ───────────────────

    public function iniciar(): void
    {
        $token = trim($_GET['token'] ?? '');
        $ip    = AdminAuditLog::getIp();

        // Rate limiting por IP (10 tentativas / 15 min)
        if (!RateLimit::allow('ativacao_token', $ip, 10, 900)) {
            $this->renderLinkInvalido(
                'Muitas tentativas. Aguarde alguns minutos e tente novamente.'
            );
            return;
        }

        if (empty($token)) {
            $this->renderLinkInvalido('Link de ativação inválido ou incompleto.');
            return;
        }

        $convite = $this->invitationModel->validar($token);

        if (!$convite) {
            RateLimit::hit('ativacao_token', $ip, 900);
            // Mensagem genérica — não revela motivo (expirado, usado, inválido…)
            $this->renderLinkInvalido(
                'Este link de ativação é inválido, expirou ou já foi utilizado. ' .
                'Solicite um novo convite ao administrador responsável.'
            );
            return;
        }

        RateLimit::reset('ativacao_token', $ip);

        // Limpar qualquer estado de ativação anterior
        $this->limparSessaoAtivacao();
        session_regenerate_id(true);

        // Iniciar estado do wizard
        Session::set(self::SESS_TOKEN,    $token);
        Session::set(self::SESS_ADMIN_ID, (int) $convite['admin_user_id']);
        Session::set(self::SESS_STEP,     1);

        $this->redirect('/admin/ativar-conta/senha');
    }

    // ── Etapa 1: Definir senha ────────────────────────────────────

    public function senha(): void
    {
        $this->requireStep(1);

        $adminId = Session::get(self::SESS_ADMIN_ID);
        $admin   = $this->adminModel->findById($adminId);
        $erros   = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $erros[] = 'Requisição inválida. Recarregue e tente novamente.';
            } else {
                $senha = $_POST['senha']              ?? '';
                $conf  = $_POST['senha_confirmacao']  ?? '';
                $erros = $this->validarPoliticaSenha($senha, $conf);

                if (empty($erros)) {
                    $senhaHash = password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);
                    Session::set(self::SESS_SENHA, $senhaHash);
                    Session::set(self::SESS_STEP, 2);
                    session_regenerate_id(true);
                    $this->redirect('/admin/ativar-conta/2fa');
                    return;
                }
            }
        }

        $pageTitle = 'Ativar Conta — Passo 1: Senha';
        require ROOT . '/admin/Views/ativacao/etapa1-senha.php';
    }

    // ── Etapa 2: Configurar 2FA ───────────────────────────────────

    public function doisFatores(): void
    {
        $this->requireStep(2);

        $adminId = Session::get(self::SESS_ADMIN_ID);
        $admin   = $this->adminModel->findById($adminId);
        $erros   = [];

        // Gerar segredo TOTP se ainda não gerado nesta sessão
        $totpRaw = Session::get(self::SESS_TOTP_RAW);
        if (!$totpRaw) {
            $totpRaw = Totp::generateSecret();
            Session::set(self::SESS_TOTP_RAW, $totpRaw);
        }

        $totpUri = Totp::getUri(TOTP_ISSUER ?? APP_NAME, $admin['email'], $totpRaw);
        $qrUrl   = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data='
                   . urlencode($totpUri);

        // Rate limiting na verificação TOTP (5 tentativas / 15 min por IP)
        $ip = AdminAuditLog::getIp();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
                $erros[] = 'Requisição inválida.';
            } elseif (!RateLimit::allow('ativacao_totp', $ip, 5, 900)) {
                $erros[] = 'Muitas tentativas incorretas. Aguarde e tente novamente.';
            } else {
                $codigo = preg_replace('/\D/', '', $_POST['totp_code'] ?? '');
                if (Totp::verify($totpRaw, $codigo)) {
                    RateLimit::reset('ativacao_totp', $ip);
                    Session::set(self::SESS_STEP, 3);
                    session_regenerate_id(true);
                    $this->redirect('/admin/ativar-conta/codigos');
                    return;
                }
                RateLimit::hit('ativacao_totp', $ip, 900);
                $erros[] = 'Código inválido. Verifique o horário do dispositivo e tente novamente.';
            }
        }

        $pageTitle = 'Ativar Conta — Passo 2: Autenticação em Dois Fatores';
        require ROOT . '/admin/Views/ativacao/etapa2-2fa.php';
    }

    // ── Etapa 3: Códigos de recuperação ──────────────────────────

    public function codigos(): void
    {
        $this->requireStep(3);

        // Gerar códigos de recuperação se ainda não gerados nesta sessão
        $codigosHashes = Session::get(self::SESS_CODIGOS);
        $codigosTxt    = Session::get(self::SESS_CODIGOS_T);

        if (!$codigosHashes) {
            [$codigosTxt, $codigosHashes] = $this->gerarCodigosRecuperacao();
            Session::set(self::SESS_CODIGOS,   $codigosHashes);
            Session::set(self::SESS_CODIGOS_T, $codigosTxt);
        }

        $adminId = Session::get(self::SESS_ADMIN_ID);
        $admin   = $this->adminModel->findById($adminId);

        $pageTitle = 'Ativar Conta — Passo 3: Códigos de Recuperação';
        require ROOT . '/admin/Views/ativacao/etapa3-codigos.php';
    }

    // ── Etapa 4: Confirmar e gravar tudo no DB ────────────────────

    public function confirmar(): void
    {
        $this->requireStep(3); // passo 3 exige ter visto os códigos

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/ativar-conta/codigos');
            return;
        }

        if (!Session::verifyCsrf($_POST['_csrf'] ?? '')) {
            $this->redirect('/admin/ativar-conta/codigos');
            return;
        }

        // Confirmar que o usuário leu os códigos
        if (($_POST['confirmar_leitura'] ?? '') !== '1') {
            Session::set('_ativ_erro_codigos', 'Confirme que anotou os códigos antes de continuar.');
            $this->redirect('/admin/ativar-conta/codigos');
            return;
        }

        $token         = Session::get(self::SESS_TOKEN);
        $adminId       = Session::get(self::SESS_ADMIN_ID);
        $senhaHash     = Session::get(self::SESS_SENHA);
        $totpRaw       = Session::get(self::SESS_TOTP_RAW);
        $codigosHashes = Session::get(self::SESS_CODIGOS);

        // Revalidar token antes de gravar (pode ter expirado durante o onboarding)
        $convite = $this->invitationModel->validar($token);
        if (!$convite || (int) $convite['admin_user_id'] !== $adminId) {
            $this->limparSessaoAtivacao();
            $this->renderLinkInvalido(
                'Seu link de ativação expirou durante o processo. ' .
                'Solicite um novo convite ao administrador.'
            );
            return;
        }

        // Validar integridade dos dados de sessão
        if (!$senhaHash || !$totpRaw || empty($codigosHashes)) {
            $this->redirect('/admin/ativar-conta/senha');
            return;
        }

        $ip        = AdminAuditLog::getIp();
        $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        // Criptografar segredo TOTP antes de armazenar
        $totpCript = Crypto::encrypt($totpRaw);

        // Transação atômica: ativar conta + consumir convite
        $this->adminModel->ativarConta($adminId, $senhaHash, $totpCript, $codigosHashes);
        $this->invitationModel->consumir($token, $ip, $userAgent);

        // Auditoria
        $admin = $this->adminModel->findById($adminId);
        $this->auditLog->registrar(
            AdminAuditLog::ACAO_CONTA_ATIVADA_CONVITE,
            $ip,
            $adminId,
            $admin['nome']   ?? '',
            $admin['perfil'] ?? '',
            "administradores:{$adminId}",
            ['via' => 'convite_onboarding', 'user_agent' => $userAgent]
        );
        $this->auditLog->registrar(
            AdminAuditLog::ACAO_CONVITE_UTILIZADO,
            $ip,
            $adminId,
            $admin['nome']   ?? '',
            $admin['perfil'] ?? '',
            "administradores:{$adminId}",
            ['invitation_id' => $convite['id']]
        );

        // Limpar estado do wizard
        $this->limparSessaoAtivacao();
        session_regenerate_id(true);

        $pageTitle = 'Conta Ativada com Sucesso';
        require ROOT . '/admin/Views/ativacao/conclusao.php';
    }

    // ── Link inválido ─────────────────────────────────────────────

    public function linkInvalido(string $motivo = ''): void
    {
        $this->renderLinkInvalido($motivo);
    }

    // ── Helpers privados ──────────────────────────────────────────

    private function requireStep(int $stepMinimo): void
    {
        if (!Session::has(self::SESS_TOKEN) || !Session::has(self::SESS_ADMIN_ID)) {
            $this->renderLinkInvalido('Sessão de ativação inválida. Acesse o link do seu e-mail novamente.');
            exit;
        }

        $step = (int) Session::get(self::SESS_STEP, 0);
        if ($step < $stepMinimo) {
            // Redirecionar para a etapa correta
            $rota = match(true) {
                $step < 1 => '/admin/ativar-conta',
                $step < 2 => '/admin/ativar-conta/senha',
                $step < 3 => '/admin/ativar-conta/2fa',
                default   => '/admin/ativar-conta/codigos',
            };
            $this->redirect($rota);
            exit;
        }

        // Bloquear acesso se já está autenticado como admin
        if (Session::has(ADMIN_SESSION)) {
            $this->redirect('/admin/dashboard');
            exit;
        }
    }

    private function limparSessaoAtivacao(): void
    {
        foreach ([
            self::SESS_TOKEN, self::SESS_ADMIN_ID, self::SESS_STEP,
            self::SESS_SENHA, self::SESS_TOTP_RAW,
            self::SESS_CODIGOS, self::SESS_CODIGOS_T,
            '_ativ_erro_codigos',
        ] as $key) {
            Session::delete($key);
        }
    }

    private function renderLinkInvalido(string $motivo): void
    {
        $pageTitle = 'Link Inválido';
        require ROOT . '/admin/Views/ativacao/link-invalido.php';
        exit;
    }

    /**
     * Valida a senha conforme política OWASP:
     *   - Min 12 caracteres
     *   - Maiúscula, minúscula, dígito, especial
     *   - Não está na lista de senhas comprometidas (amostra local)
     *   - Confirmação idêntica
     */
    private function validarPoliticaSenha(string $senha, string $confirmacao): array
    {
        $erros = [];

        if (strlen($senha) < self::POLITICA_SENHA_MIN) {
            $erros[] = 'A senha deve ter no mínimo ' . self::POLITICA_SENHA_MIN . ' caracteres.';
        }
        if (!preg_match('/[A-Z]/', $senha)) {
            $erros[] = 'A senha deve conter ao menos uma letra maiúscula.';
        }
        if (!preg_match('/[a-z]/', $senha)) {
            $erros[] = 'A senha deve conter ao menos uma letra minúscula.';
        }
        if (!preg_match('/[0-9]/', $senha)) {
            $erros[] = 'A senha deve conter ao menos um número.';
        }
        if (!preg_match('/[^a-zA-Z0-9]/', $senha)) {
            $erros[] = 'A senha deve conter ao menos um caractere especial (ex: !@#$%^&*).';
        }
        if (in_array(strtolower($senha), array_map('strtolower', self::POLITICA_SENHA_COMUNS), true)) {
            $erros[] = 'Esta senha é muito comum. Escolha uma senha mais única.';
        }
        if (!empty($erros)) {
            return $erros; // não verificar confirmação antes de corrigir a senha
        }
        if ($senha !== $confirmacao) {
            $erros[] = 'As senhas não conferem.';
        }

        return $erros;
    }

    /**
     * Gera 8 códigos de recuperação únicos.
     * Retorna [array_txt, array_hashes].
     */
    private function gerarCodigosRecuperacao(): array
    {
        $chars   = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codigos = [];
        $hashes  = [];

        for ($i = 0; $i < 8; $i++) {
            $raw = '';
            for ($j = 0; $j < 8; $j++) {
                $raw .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $codigo    = substr($raw, 0, 4) . '-' . substr($raw, 4);
            $codigos[] = $codigo;
            $hashes[]  = password_hash($codigo, PASSWORD_BCRYPT, ['cost' => 10]);
        }

        return [$codigos, $hashes];
    }
}
