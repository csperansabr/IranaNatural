<?php
namespace App\Services;

/**
 * Textos de SEO das páginas institucionais e de categoria (v8.6).
 *
 * Fonte: "Iraná Natural: SEO e presença digital (consolidado)", 14/12/2026, seções 5.1 e 5.2.
 * Categorias: o título e a descrição SEO preenchidos no painel (migration v8.6) têm
 * prioridade; os daqui são o padrão quando o campo está vazio. H1 e texto visível da
 * categoria ficam só aqui, indexados pelo slug. Categoria sem entrada usa o cadastro.
 *
 * Os títulos já trazem a marca: o layout não acrescenta sufixo.
 */
class SeoConteudo
{
    public const HOME = [
        'title'       => 'Incensos, Banhos de Ervas e Chás Artesanais | Iraná Natural',
        'description' => 'Incensos, banhos de ervas e chás artesanais feitos à mão. Envio para todo o Brasil e entrega em Porto Alegre e região.',
        'linha_h1'    => 'Incensos, banhos de ervas e chás artesanais',
    ];

    public const PRODUTOS = [
        'title'       => 'Produtos Artesanais com Ervas | Iraná Natural',
        'description' => 'Conheça os incensos, banhos de ervas e chás artesanais da Iraná Natural. Envio para todo o Brasil.',
    ];

    /** Telefone e perfis usados no JSON-LD da loja (valores públicos, já exibidos no site). */
    public const TELEFONE  = '+55-51-99229-6036';
    public const SAME_AS   = ['https://www.instagram.com/irana.natural/'];
    public const DIAS_DEVOLUCAO = 7; // conforme /trocas (arrependimento, CDC art. 49)

    private const CATEGORIAS = [
        'banhos' => [
            'title'       => 'Banhos de Ervas Artesanais | Iraná Natural',
            'description' => 'Banhos de ervas para rituais de limpeza, proteção e harmonização. Sete composições, com envio para todo o Brasil.',
            'h1'          => 'Banhos de Ervas Artesanais',
            'texto'       => [
                'O banho de ervas é um costume passado de geração em geração: um momento de pausa para colocar intenção no cuidado de si. Na Iraná Natural, cada composição é preparada à mão, com ervas selecionadas e um propósito claro. Para um ritual de limpeza e novos começos, há o Alvorada, com alecrim, eucalipto e manjericão. Para proteção e força interior, o Raízes reúne guiné, alecrim e arruda, e o Sentinela traz assa-peixe e folha de café. O Florescer acompanha intenções de prosperidade e alegria; o Horizonte, de clareza; o Renovar, de vitalidade; e o Ascenção, de harmonização.',
            ],
            'uso_titulo'  => 'Como preparar',
            'uso'         => 'Deixe as ervas em infusão em água quente por 30 minutos ou em água fria por 12 horas, coe e siga a orientação do rótulo. Uso externo, ligado a práticas espirituais e de autocuidado; não substitui cuidado médico.',
        ],
        'incensos' => [
            'title'       => 'Incensos Naturais Artesanais | Iraná Natural',
            'description' => 'Incensos artesanais com ervas e resinas para defumação, oração e meditação. Envio para todo o Brasil.',
            'h1'          => 'Incensos Naturais Artesanais',
            'texto'       => [
                'Os incensos da Iraná Natural são feitos para defumar ambientes e acompanhar orações, meditações e rituais. Cada um tem um propósito e uma composição própria de ervas e resinas. O Aruanda, com arruda, sândalo e cravo, é voltado à proteção e à limpeza energética. O Talismã leva resina de olíbano, mirra, sândalo, alecrim e arruda e acompanha intenções de prosperidade. O Sereno, com lavanda, camomila, olíbano e rosa vermelha, convida à calma. O Rubro, com rosa vermelha, mirra, sândalo e lavanda, fala de autoestima. Candeia e Púrpura completam a linha, para momentos de renovação e introspecção.',
            ],
            'uso_titulo'  => 'Como usar',
            'uso'         => 'Acenda a ponta, aguarde alguns segundos, apague a chama e deixe a brasa liberar a fumaça. Use um suporte adequado, em ambiente ventilado e longe de crianças, animais e materiais inflamáveis.',
        ],
        'chas' => [
            'title'       => 'Chás Artesanais de Ervas | Iraná Natural',
            'description' => 'Blends artesanais de ervas, flores e frutas para o seu ritual diário. Envio para todo o Brasil.',
            'h1'          => 'Chás Artesanais de Ervas',
            'texto'       => [
                'Os chás da Iraná Natural são blends preparados à mão, com ervas, flores e frutas, para quem gosta de transformar uma xícara em pausa. Desatar combina abacaxi, erva-doce, hortelã, manjericão e pitanga. Flor do Tempo, Sol do Meio Dia e Sonhos de Lavanda completam as opções de infusão, e o Mateando é o blend para acrescentar ao chimarrão.',
            ],
            'uso_titulo'  => 'Como preparar a infusão',
            'uso'         => '1 colher de chá em 200 ml de água quente, sem ferver (cerca de 80 °C), por 5 minutos. Não substitui acompanhamento médico. Gestantes, lactantes e crianças devem consumir sob orientação profissional.',
        ],
        // v8.8: título e descrição do relatório de conteúdo (§5); texto só com o que as
        // páginas dos dois tabacos já dizem. Sem bloco de uso até haver modo de uso cadastrado.
        'tabacos' => [
            'title'       => 'Tabacos Artesanais para Rituais | Iraná Natural',
            'description' => 'Tabacos artesanais e misturas rituais preparados com intenção, para momentos de oração, meditação e introspecção.',
            'h1'          => 'Tabacos Artesanais para Rituais',
            'texto'       => [
                'Os tabacos da Iraná Natural são preparados artesanalmente, com intenção, para acompanhar práticas de oração, meditação, contemplação e introspecção. O Entre Mundos é voltado ao silêncio interior, à intuição e à conexão espiritual. O Chama do Norte acompanha momentos de foco, coragem e alinhamento pessoal.',
            ],
        ],
    ];

    /** Conteúdo de SEO da categoria, ou null quando o slug não tem texto próprio. */
    public static function categoria(string $slug): ?array
    {
        return self::CATEGORIAS[$slug] ?? null;
    }

    /** Codifica um bloco JSON-LD de forma segura para <script> (sem "</" literal). */
    public static function jsonLd(array $dados): string
    {
        return json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    }

    /** JSON-LD da loja (OnlineStore) com a política de devolução, para a home. */
    /** @id da loja: liga o OnlineStore da home ao seller das ofertas (v8.8). */
    public static function lojaId(): string
    {
        return APP_URL . '/#loja';
    }

    public static function lojaJsonLd(): array
    {
        return [
            '@context'  => 'https://schema.org',
            '@type'     => 'OnlineStore',
            '@id'       => self::lojaId(),
            'name'      => APP_NAME,
            'url'       => APP_URL . '/',
            'logo'      => APP_URL . '/assets/images/logo.png',
            'telephone' => self::TELEFONE,
            'sameAs'    => self::SAME_AS,
            'hasMerchantReturnPolicy' => self::politicaDevolucao(),
        ];
    }

    /**
     * MerchantReturnPolicy conforme /trocas: arrependimento em até 7 dias corridos do
     * recebimento, devolução pelo correio para a loja (Brasil), frete de retorno por conta
     * do cliente; em defeito, avaria ou divergência o frete de retorno é da loja (v8.8).
     * Usada no OnlineStore (home) e no offers de cada produto.
     */
    public static function politicaDevolucao(): array
    {
        return [
            '@type'                => 'MerchantReturnPolicy',
            'applicableCountry'    => 'BR',
            'returnPolicyCountry'  => 'BR',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays'   => self::DIAS_DEVOLUCAO,
            'returnMethod'         => 'https://schema.org/ReturnByMail',
            'returnFees'           => 'https://schema.org/ReturnFeesCustomerResponsibility',
            'customerRemorseReturnFees' => 'https://schema.org/ReturnFeesCustomerResponsibility',
            'itemDefectReturnFees' => 'https://schema.org/FreeReturn',
            'merchantReturnLink'   => APP_URL . '/trocas',
        ];
    }

    /**
     * JSON-LD Product de uma página de produto (ponto único para todos os produtos).
     * O frete (shippingDetails) fica de fora de propósito: /envio não tem valor nem
     * prazo fixos e o frete é configurado no Merchant Center (decisão de 16/12/2026).
     * Sem aggregateRating/review: a loja não coleta avaliações de produto.
     */
    public static function produtoJsonLd(array $produto, string $url, array $imagens): array
    {
        return [
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => $produto['nome'],
            'sku'         => 'IRN-' . (int)$produto['id'], // mesmo g:id do feed do Merchant Center (v8.8)
            'description' => strip_tags($produto['descricao_curta'] ?: ''),
            'image'       => array_values($imagens),
            'url'         => $url,
            'brand'       => ['@type' => 'Brand', 'name' => APP_NAME],
            'offers'      => [
                '@type'         => 'Offer',
                'url'           => $url,
                'price'         => number_format((float)$produto['preco_venda'], 2, '.', ''),
                'priceCurrency' => 'BRL',
                'availability'  => (int)$produto['estoque_atual'] > 0
                                    ? 'https://schema.org/InStock'
                                    : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller'        => ['@type' => 'OnlineStore', '@id' => self::lojaId(), 'name' => APP_NAME],
                'hasMerchantReturnPolicy' => self::politicaDevolucao(),
            ],
        ];
    }

    /**
     * BreadcrumbList. Cada item: ['nome' => ..., 'url' => ...]; o último pode vir sem url
     * (página atual), como recomenda o Google.
     */
    public static function breadcrumbJsonLd(array $itens): array
    {
        $lista = [];
        foreach (array_values($itens) as $i => $item) {
            $el = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $item['nome']];
            if (!empty($item['url'])) {
                $el['item'] = $item['url'];
            }
            $lista[] = $el;
        }
        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $lista,
        ];
    }
}
