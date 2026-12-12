<?php
namespace App\Services;

use App\Core\Database;
use App\Models\Configuracao;

/**
 * Feed de produtos para o Google Merchant Center (v8.4).
 *
 * Gera um RSS 2.0 com o namespace g: (http://base.google.com/ns/1.0), conforme a
 * especificação de dados de produto do Google. O feed é montado a cada requisição
 * a partir da tabela produtos — não existe arquivo estático para manter.
 *
 * Usado por:
 *   - FeedController (rota pública /feed/google.xml, buscada pelo Merchant Center)
 *   - GoogleShoppingController (diagnóstico e download no admin)
 *
 * Mapeamento:
 *   g:id                      "IRN-{id}" (estável; não muda se o SKU mudar)
 *   g:title                   nome (máx. 150)
 *   g:description             descricao_completa sem Markdown → descricao_curta → nome (máx. 5000)
 *   g:link                    APP_URL/produtos/{categoria}/{slug}
 *   g:image_link              imagem principal; g:additional_image_link até 10 extras
 *   g:availability            estoque_atual > 0 ? in_stock : out_of_stock
 *   g:price                   preco_venda "0.00 BRL"
 *   g:condition               new
 *   g:brand                   marca do produto ou configuracoes.google_feed_marca
 *   g:gtin                    se cadastrado e válido; senão g:identifier_exists = no
 *   g:google_product_category categorias.google_categoria_id (se definido)
 *   g:product_type            nome da categoria
 *   g:shipping_weight         peso (kg)
 *
 * Fica fora do feed (e aparece no diagnóstico): produto inativo, marcado como
 * "fora do Google", sem imagem ou com preço zero.
 */
class GoogleMerchantFeed
{
    public const LIMITE_TITULO    = 150;
    public const LIMITE_DESCRICAO = 5000;
    public const LIMITE_MARCA     = 70;
    public const MAX_IMAGENS_EXTRAS = 10;

    /**
     * Monta itens + diagnóstico.
     *
     * @return array{ativo: bool, marca_padrao: string, itens: array, excluidos: array, avisos: array}
     */
    public function montar(): array
    {
        $cfg         = new Configuracao();
        $ativo       = (string) $cfg->get('google_feed_ativo', '1') === '1';
        $marcaPadrao = trim((string) $cfg->get('google_feed_marca', 'Iraná Natural'));

        $itens = $excluidos = $avisos = [];

        foreach ($this->buscarProdutos() as $p) {
            $nome = (string) $p['nome'];

            // ── Motivos de exclusão ─────────────────────────────────
            $motivos = [];
            if ((int) $p['ativo'] !== 1)                       $motivos[] = 'produto inativo (rascunho)';
            if ((int) ($p['google_feed'] ?? 1) !== 1)          $motivos[] = 'marcado para não publicar no Google';
            if ((float) $p['preco_venda'] <= 0)                $motivos[] = 'preço zerado';
            $imagens = $this->imagens($p);
            if (empty($imagens))                               $motivos[] = 'sem imagem';

            if ($motivos) {
                $excluidos[] = ['id' => (int) $p['id'], 'nome' => $nome, 'motivos' => $motivos];
                continue;
            }

            // ── Montagem do item ────────────────────────────────────
            $marca = trim((string) ($p['marca'] ?? '')) ?: $marcaPadrao;
            $gtin  = preg_replace('/\D/', '', (string) ($p['gtin'] ?? ''));
            $gtinValido = $gtin !== '' && self::gtinValido($gtin);

            $descricao = self::textoPlano((string) ($p['descricao_completa'] ?? ''));
            if ($descricao === '') $descricao = self::textoPlano((string) ($p['descricao_curta'] ?? ''));

            $item = [
                'g:id'           => 'IRN-' . (int) $p['id'],
                'g:title'        => self::cortar(self::textoPlano($nome), self::LIMITE_TITULO),
                'g:description'  => self::cortar($descricao !== '' ? $descricao : self::textoPlano($nome), self::LIMITE_DESCRICAO),
                'g:link'         => APP_URL . '/produtos/' . rawurlencode((string) $p['categoria_slug']) . '/' . rawurlencode((string) $p['slug']),
                'g:image_link'   => $imagens[0],
                'g:additional_image_link' => array_slice($imagens, 1, self::MAX_IMAGENS_EXTRAS),
                'g:availability' => (int) $p['estoque_atual'] > 0 ? 'in_stock' : 'out_of_stock',
                'g:price'        => number_format((float) $p['preco_venda'], 2, '.', '') . ' BRL',
                'g:condition'    => 'new',
                'g:brand'        => self::cortar($marca, self::LIMITE_MARCA),
                'g:product_type' => self::textoPlano((string) $p['categoria_nome']),
            ];
            if ($gtinValido) {
                $item['g:gtin'] = $gtin;
            } else {
                $item['g:identifier_exists'] = 'no';
            }
            if (!empty($p['google_categoria_id'])) {
                $item['g:google_product_category'] = (string) (int) $p['google_categoria_id'];
            }
            if ((float) ($p['peso'] ?? 0) > 0) {
                $item['g:shipping_weight'] = number_format((float) $p['peso'], 3, '.', '') . ' kg';
            }

            // ── Avisos (item vai no feed, mas pode ser melhorado) ───
            $av = [];
            if ($gtin !== '' && !$gtinValido)                     $av[] = 'GTIN cadastrado é inválido (dígito verificador) — enviado sem GTIN';
            if (trim((string) ($p['descricao_completa'] ?? '')) === '') $av[] = 'sem descrição completa';
            if (empty($p['google_categoria_id']))                 $av[] = 'categoria sem ID do Google';
            if (mb_strlen($nome) > self::LIMITE_TITULO)           $av[] = 'nome com mais de 150 caracteres (cortado)';
            if ((int) $p['estoque_atual'] <= 0)                   $av[] = 'sem estoque (enviado como out_of_stock)';
            if ($marca === '')                                    $av[] = 'sem marca';
            if ($av) {
                $avisos[] = ['id' => (int) $p['id'], 'nome' => $nome, 'avisos' => $av];
            }

            $itens[] = $item;
        }

        return [
            'ativo'        => $ativo,
            'marca_padrao' => $marcaPadrao,
            'itens'        => $ativo ? $itens : [],
            'excluidos'    => $excluidos,
            'avisos'       => $avisos,
            'total_validos'=> count($itens),
        ];
    }

    /** XML RSS 2.0 do feed. */
    public function xml(?array $dados = null): string
    {
        $dados ??= $this->montar();
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $x  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $x .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n";
        $x .= "  <channel>\n";
        $x .= '    <title>' . $e('Iraná Natural') . "</title>\n";
        $x .= '    <link>' . $e(APP_URL . '/') . "</link>\n";
        $x .= '    <description>' . $e('Produtos naturais artesanais — Iraná Natural') . "</description>\n";

        foreach ($dados['itens'] as $item) {
            $x .= "    <item>\n";
            foreach ($item as $tag => $valor) {
                foreach ((array) $valor as $v) {
                    $x .= "      <{$tag}>" . $e((string) $v) . "</{$tag}>\n";
                }
            }
            $x .= "    </item>\n";
        }

        $x .= "  </channel>\n</rss>\n";
        return $x;
    }

    // ────────────────────────────────────────────────────────────────

    private function buscarProdutos(): array
    {
        $db = Database::getInstance();

        // p.* (e SELECT * em categorias) em vez de colunas explícitas: o feed
        // continua funcionando, com valores padrão, antes da migration v8.4.
        $stmt = $db->prepare(
            "SELECT p.*, c.nome AS categoria_nome, c.slug AS categoria_slug,
                    (SELECT GROUP_CONCAT(caminho ORDER BY principal DESC, ordem ASC SEPARATOR '|')
                       FROM imagens_produtos WHERE produto_id = p.id) AS todas_imagens
               FROM produtos p
               JOIN categorias c ON c.id = p.categoria_id
              ORDER BY p.nome ASC"
        );
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $googleCat = [];
        foreach ($db->query("SELECT * FROM categorias")->fetchAll() as $c) {
            $googleCat[(int) $c['id']] = $c['google_categoria_id'] ?? null;
        }
        foreach ($rows as &$r) {
            $r['google_categoria_id'] = $googleCat[(int) $r['categoria_id']] ?? null;
        }
        unset($r);
        return $rows;
    }

    /** URLs absolutas das imagens (principal primeiro). */
    private function imagens(array $p): array
    {
        $out = [];
        foreach (array_filter(explode('|', (string) ($p['todas_imagens'] ?? ''))) as $caminho) {
            $segmentos = array_map('rawurlencode', explode('/', ltrim($caminho, '/')));
            $out[] = rtrim(UPLOAD_URL, '/') . '/' . implode('/', $segmentos);
        }
        return $out;
    }

    /** Remove Markdown/HTML e normaliza espaços (o Google exige texto puro). */
    public static function textoPlano(string $t): string
    {
        $t = strip_tags($t);
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', $t);      // [texto](url)
        $t = preg_replace('/(\*\*|__|\*|_|`|~~)/u', '', $t);           // ênfase
        $t = preg_replace('/^\s{0,3}(#{1,6}|>|[-*+]|\d+\.)\s+/mu', '', $t); // títulos, citações, listas
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t);  // controle (XML inválido)
        $t = preg_replace('/\s+/u', ' ', $t);
        return trim((string) $t);
    }

    private static function cortar(string $t, int $max): string
    {
        if (mb_strlen($t) <= $max) return $t;
        return rtrim(mb_substr($t, 0, $max - 1)) . '…';
    }

    /** Valida GTIN-8/12/13/14 pelo dígito verificador GS1. */
    public static function gtinValido(string $gtin): bool
    {
        if (!preg_match('/^\d{8}$|^\d{12,14}$/', $gtin)) return false;
        if (preg_match('/^0+$/', $gtin)) return false;
        $digitos = str_split(strrev(substr($gtin, 0, -1)));
        $soma = 0;
        foreach ($digitos as $i => $d) {
            $soma += (int) $d * ($i % 2 === 0 ? 3 : 1);
        }
        return (10 - ($soma % 10)) % 10 === (int) substr($gtin, -1);
    }
}
