<?php
namespace App\Core;

/**
 * Processamento de imagens enviadas (v8.9) — PHP puro com a extensão GD.
 *
 * Cada imagem processada gera, em UPLOAD_DIR/{subdir}/:
 *   {nome}.jpg          JPEG mestre (lado maior limitado pelo perfil, qualidade 82, progressivo).
 *                       É o arquivo gravado no banco e o usado no feed do Google, no JSON-LD e no og:image.
 *   {nome}-{L}.webp     variantes WebP (lado maior = L, qualidade 80) usadas nas páginas do site.
 *
 * Regras:
 *   - nunca sobrescreve: o nome leva sufixo aleatório e é conferido antes de gravar;
 *   - corrige a rotação EXIF, descarta metadados e achata transparência sobre fundo branco;
 *   - nunca amplia: imagem menor que o limite mantém o tamanho original;
 *   - sem suporte a WebP no GD, grava só o JPEG mestre (o site cai no JPEG automaticamente).
 */
final class Imagem
{
    public const QUALIDADE_JPEG = 82;
    public const QUALIDADE_WEBP = 80;

    /** Tamanho máximo do arquivo enviado (bytes). */
    public const TAMANHO_MAXIMO = 10 * 1024 * 1024;

    /** Limite de pixels decodificados (evita estourar memória com fotos gigantes). */
    private const MAX_PIXELS = 50_000_000;

    /**
     * Perfis por pasta de upload.
     *   lado      lado maior do JPEG mestre
     *   variantes lados maiores das variantes WebP
     *   minimo    menor lado recomendado (só gera aviso)
     */
    public const PERFIS = [
        'produtos'    => ['lado' => 1600, 'variantes' => [1200, 800, 400], 'minimo' => 500],
        'banners'     => ['lado' => 1920, 'variantes' => [1200, 800],      'minimo' => 0],
        'categorias'  => ['lado' => 1200, 'variantes' => [800, 400],       'minimo' => 0],
        'depoimentos' => ['lado' => 400,  'variantes' => [],               'minimo' => 0],
    ];

    /** Avisos não bloqueantes da última chamada a processar() (ex.: imagem abaixo do mínimo). */
    public static array $avisos = [];

    // ── Diagnóstico ──────────────────────────────────────────────────────────

    /** GD com JPEG disponível: requisito mínimo para processar. */
    public static function disponivel(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagejpeg');
    }

    /** GD consegue gravar WebP. */
    public static function suportaWebp(): bool
    {
        if (!function_exists('imagewebp') || !function_exists('gd_info')) return false;
        $info = gd_info();
        return !empty($info['WebP Support']);
    }

    /** Resumo do que o servidor suporta (exibido em /admin/configuracoes). */
    public static function suporte(): array
    {
        $gd = function_exists('gd_info') ? gd_info() : [];
        return [
            'gd'                  => !empty($gd),
            'gd_versao'           => $gd['GD Version'] ?? null,
            'jpeg'                => !empty($gd['JPEG Support']),
            'png'                 => !empty($gd['PNG Support']),
            'webp'                => self::suportaWebp(),
            'webp_leitura'        => function_exists('imagecreatefromwebp'),
            'exif'                => function_exists('exif_read_data'),
            'imagick'             => extension_loaded('imagick'),
            'php'                 => PHP_VERSION,
            'memory_limit'        => (string) ini_get('memory_limit'),
            'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
            'post_max_size'       => (string) ini_get('post_max_size'),
        ];
    }

    // ── Caminhos ─────────────────────────────────────────────────────────────

    /** "produtos/x.jpg" + 800 → "produtos/x-800.webp" */
    public static function caminhoVariante(string $caminho, int $lado): string
    {
        $base = preg_replace('/\.[a-z0-9]+$/i', '', $caminho);
        return $base . '-' . $lado . '.webp';
    }

    /** Nome-base padronizado: slug do produto/categoria (o sufixo aleatório vem em nomeLivre). */
    public static function nomeBase(string $texto): string
    {
        $slug = Helper::slug($texto);
        $slug = trim(substr($slug, 0, 60), '-');
        return $slug !== '' ? $slug : 'imagem';
    }

    // ── Processamento ────────────────────────────────────────────────────────

    /**
     * Processa $origem e grava as versões em $dirDestino/{subdir}.
     *
     * @param string      $origem     arquivo de imagem (tmp do upload ou arquivo do backup)
     * @param string      $subdir     pasta lógica (chave de PERFIS), ex.: 'produtos'
     * @param string      $texto      texto que dá nome ao arquivo (slug do produto, nome da categoria...)
     * @param string|null $erro       mensagem quando retorna null
     * @param string|null $dirDestino raiz de gravação (padrão UPLOAD_DIR; o script de conversão usa outra)
     * @return array{caminho:string,largura:int,altura:int,variantes:array<int,string>}|null
     */
    public static function processar(string $origem, string $subdir, string $texto, ?string &$erro = null, ?string $dirDestino = null): ?array
    {
        self::$avisos = [];
        $erro = null;

        if (!self::disponivel()) { $erro = 'Extensão GD indisponível no servidor.'; return null; }
        $perfil = self::PERFIS[$subdir] ?? ['lado' => 1600, 'variantes' => [], 'minimo' => 0];

        $info = @getimagesize($origem);
        if (!$info) { $erro = 'Arquivo não é uma imagem válida.'; return null; }
        [$w, $h, $tipo] = [$info[0], $info[1], $info[2]];
        if ($w < 1 || $h < 1) { $erro = 'Imagem com dimensões inválidas.'; return null; }
        if ($w * $h > self::MAX_PIXELS) { $erro = "Imagem grande demais ({$w}x{$h}). Reduza para até 50 megapixels."; return null; }

        self::garantirMemoria($w, $h);

        $src = match ($tipo) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($origem),
            IMAGETYPE_PNG  => @imagecreatefrompng($origem),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($origem) : false,
            IMAGETYPE_GIF  => @imagecreatefromgif($origem),
            default        => false,
        };
        if (!$src) { $erro = 'Formato não suportado (use JPG, PNG ou WEBP).'; return null; }

        if ($tipo === IMAGETYPE_JPEG) {
            $src = self::corrigirOrientacao($src, $origem);
        }
        $w = imagesx($src);
        $h = imagesy($src);

        if ($perfil['minimo'] > 0 && min($w, $h) < $perfil['minimo']) {
            self::$avisos[] = "imagem com {$w}x{$h}px; o Google Merchant exige no mínimo {$perfil['minimo']}x{$perfil['minimo']}px";
        }

        $raiz = rtrim($dirDestino ?? UPLOAD_DIR, '/\\') . '/';
        $dir  = $raiz . $subdir;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            imagedestroy($src);
            $erro = 'Não foi possível criar a pasta de destino.';
            return null;
        }

        $variantes = self::suportaWebp() ? $perfil['variantes'] : [];
        $nome      = self::nomeLivre($dir, self::nomeBase($texto), $variantes);
        $gravados  = [];

        try {
            // JPEG mestre
            $mestre = self::redimensionar($src, $perfil['lado']);
            imageinterlace($mestre, true);
            $arqMestre = "{$dir}/{$nome}.jpg";
            if (!imagejpeg($mestre, $arqMestre, self::QUALIDADE_JPEG)) {
                throw new \RuntimeException('Falha ao gravar o JPEG.');
            }
            $gravados[] = $arqMestre;
            $largura = imagesx($mestre);
            $altura  = imagesy($mestre);
            imagedestroy($mestre);

            // Variantes WebP
            $urls = [];
            foreach ($variantes as $lado) {
                $v = self::redimensionar($src, $lado);
                $arq = "{$dir}/{$nome}-{$lado}.webp";
                if (!imagewebp($v, $arq, self::QUALIDADE_WEBP)) {
                    imagedestroy($v);
                    throw new \RuntimeException('Falha ao gravar o WebP.');
                }
                imagedestroy($v);
                $gravados[] = $arq;
                $urls[$lado] = "{$subdir}/{$nome}-{$lado}.webp";
            }
        } catch (\Throwable $e) {
            // Remove apenas os arquivos que esta chamada acabou de criar.
            foreach ($gravados as $g) { if (is_file($g)) @unlink($g); }
            imagedestroy($src);
            $erro = $e->getMessage();
            return null;
        }

        imagedestroy($src);
        return [
            'caminho'   => "{$subdir}/{$nome}.jpg",
            'largura'   => $largura,
            'altura'    => $altura,
            'variantes' => $urls,
        ];
    }

    /** Escolhe um nome cujo mestre e variantes ainda não existem (nunca sobrescreve). */
    private static function nomeLivre(string $dir, string $base, array $variantes): string
    {
        for ($i = 0; $i < 20; $i++) {
            $nome = $base . '-' . bin2hex(random_bytes(3));
            if (is_file("{$dir}/{$nome}.jpg")) continue;
            foreach ($variantes as $lado) {
                if (is_file("{$dir}/{$nome}-{$lado}.webp")) continue 2;
            }
            return $nome;
        }
        throw new \RuntimeException('Não foi possível gerar um nome de arquivo livre.');
    }

    /** Cópia em RGB com fundo branco, lado maior <= $lado (nunca amplia). */
    private static function redimensionar(\GdImage $src, int $lado): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $escala = min(1, $lado / max($w, $h));
        $nw = max(1, (int) round($w * $escala));
        $nh = max(1, (int) round($h * $escala));

        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $dst;
    }

    /** Aplica a orientação EXIF (fotos de celular) — os metadados não são copiados. */
    private static function corrigirOrientacao(\GdImage $img, string $arquivo): \GdImage
    {
        if (!function_exists('exif_read_data')) return $img;
        $exif = @exif_read_data($arquivo);
        $o = (int) ($exif['Orientation'] ?? 1);
        $girada = match ($o) {
            3       => imagerotate($img, 180, 0),
            6       => imagerotate($img, -90, 0),
            8       => imagerotate($img, 90, 0),
            default => null,
        };
        if ($girada) { imagedestroy($img); return $girada; }
        return $img;
    }

    /** Eleva o memory_limit se a imagem decodificada não couber (GD usa ~5 bytes/pixel + cópias). */
    private static function garantirMemoria(int $w, int $h): void
    {
        $necessario = (int) ($w * $h * 5 * 2.2) + 32 * 1024 * 1024;
        $atual = self::bytes((string) ini_get('memory_limit'));
        if ($atual > 0 && $atual < memory_get_usage() + $necessario) {
            @ini_set('memory_limit', (string) max($necessario + memory_get_usage(), 256 * 1024 * 1024));
        }
    }

    private static function bytes(string $valor): int
    {
        $valor = trim($valor);
        if ($valor === '' || $valor === '-1') return -1;
        $n = (int) $valor;
        return match (strtolower(substr($valor, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }
}
