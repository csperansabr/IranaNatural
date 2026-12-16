<?php
namespace Admin\Controllers;

use App\Models\Categoria;
use App\Core\Helper;

class CategoriasController extends AdminController
{
    private Categoria $model;

    public function __construct() { $this->model = new Categoria(); }

    public function index(): void
    {
        $categorias = $this->model->findAll('', [], 'nome ASC');
        $flash = $this->getFlash();
        $this->render('categorias/index', compact('categorias', 'flash'));
    }

    public function novo(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->salvar();
            return;
        }
        $categoria = null;
        $flash = $this->getFlash();
        $temSeo = $this->model->temColunasSeo();
        $this->render('categorias/form', compact('categoria', 'flash', 'temSeo'));
    }

    public function editar(int $id): void
    {
        $categoria = $this->model->findById($id);
        if (!$categoria) { $this->redirect('/admin/categorias'); return; }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->salvar($id);
            return;
        }
        $flash = $this->getFlash();
        $temSeo = $this->model->temColunasSeo();
        $this->render('categorias/form', compact('categoria', 'flash', 'temSeo'));
    }

    private function salvar(?int $id = null): void
    {
        $nome  = trim($_POST['nome'] ?? '');
        $desc  = trim($_POST['descricao'] ?? '');
        $ordem = (int)($_POST['ordem'] ?? 0);
        $ativo = isset($_POST['ativo']) ? 1 : 0;

        if (!$nome) {
            $this->flash('error', 'Nome é obrigatório.');
            $this->redirect($id ? "/admin/categorias/{$id}/editar" : '/admin/categorias/nova');
            return;
        }

        $slug = Helper::slug($nome);
        $data = ['nome' => $nome, 'slug' => $slug, 'descricao' => $desc, 'ordem' => $ordem, 'ativo' => $ativo];

        // SEO (v8.6) — só grava se a migration v8.6 já foi aplicada
        if ($this->model->temColunasSeo()) {
            $data['seo_titulo']    = mb_substr(trim($_POST['seo_titulo'] ?? ''), 0, 70) ?: null;
            $data['seo_descricao'] = mb_substr(trim($_POST['seo_descricao'] ?? ''), 0, 160) ?: null;
        }

        // Imagem
        if (!empty($_FILES['imagem']['name'])) {
            $img = Helper::uploadImagem($_FILES['imagem'], 'categorias', 'categoria-' . $slug, $erroImg);
            if ($img) {
                $data['imagem'] = $img['caminho'];
            } else {
                // Salva os demais campos e avisa; a imagem anterior é mantida.
                $avisoImg = 'Imagem não enviada: ' . ($erroImg ?? 'arquivo inválido') . '.';
            }
        }

        if ($id) {
            // v8.6: o slug é a URL pública da categoria; renomear não pode mudá-la.
            unset($data['slug']);
            $this->model->update($id, $data);
            $this->flash(isset($avisoImg) ? 'error' : 'success', isset($avisoImg) ? 'Categoria atualizada com sucesso. ' . $avisoImg : 'Categoria atualizada com sucesso.');
            $this->redirect("/admin/categorias/{$id}/editar");
        } else {
            $newId = $this->model->insert($data);
            $this->flash(isset($avisoImg) ? 'error' : 'success', isset($avisoImg) ? 'Categoria criada com sucesso. ' . $avisoImg : 'Categoria criada com sucesso.');
            $this->redirect("/admin/categorias/{$newId}/editar");
        }
    }

    public function excluir(int $id): void
    {
        $this->model->delete($id);
        $this->flash('success', 'Categoria excluída.');
        $this->redirect('/admin/categorias');
    }
}
