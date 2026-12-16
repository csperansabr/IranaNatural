<?php
namespace App\Core;

abstract class Controller
{
    protected function render(string $view, array $data = [], string $layout = 'default'): void
    {
        extract($data);
        $viewFile   = APP_VIEWS_DIR . "/{$view}.php";
        $layoutFile = APP_VIEWS_DIR . "/layouts/{$layout}.php";

        if (!file_exists($viewFile)) {
            die("View não encontrada: {$view}");
        }

        ob_start();
        require $viewFile;
        $content = ob_get_clean();

        require $layoutFile;
    }

    protected function redirect(string $url): void
    {
        header("Location: {$url}");
        exit;
    }

    protected function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function notFound(): void
    {
        http_response_code(404);
        // 404 sem canonical e fora do índice (v8.8)
        $meta = [
            'title'       => 'Página não encontrada — ' . APP_NAME,
            'description' => 'A página procurada não existe. Veja os produtos da ' . APP_NAME . '.',
            'robots'      => 'noindex',
        ];
        $content = '';
        $layout = APP_VIEWS_DIR . '/layouts/default.php';
        ob_start();
        require APP_VIEWS_DIR . '/errors/404.php';
        $content = ob_get_clean();
        require $layout;
    }
}
