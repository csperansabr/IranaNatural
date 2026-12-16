<?php
namespace App\Models;

use App\Core\Model;

class Categoria extends Model
{
    protected string $table = 'categorias';

    public function allAtivas(): array
    {
        return $this->findAll('ativo = 1', [], 'nome ASC');
    }

    public function findBySlug(string $slug): ?array
    {
        return $this->queryOne("SELECT * FROM categorias WHERE slug = ? AND ativo = 1", [$slug]);
    }

    /** v8.6: true quando a migration v8.6 (seo_titulo/seo_descricao) já foi aplicada. */
    public function temColunasSeo(): bool
    {
        static $existe = null;
        if ($existe === null) {
            $row = $this->queryOne(
                "SELECT COUNT(*) AS n FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categorias'
                    AND COLUMN_NAME IN ('seo_titulo', 'seo_descricao')"
            );
            $existe = (int) ($row['n'] ?? 0) === 2;
        }
        return $existe;
    }

    public function withProductCount(): array
    {
        return $this->query(
            "SELECT c.*, COUNT(p.id) as total_produtos, MAX(p.atualizado_em) as produtos_atualizados_em
             FROM categorias c
             LEFT JOIN produtos p ON p.categoria_id = c.id AND p.ativo = 1
             WHERE c.ativo = 1
             GROUP BY c.id
             ORDER BY c.nome ASC"
        );
    }
}
