<?php
class Controller {
    public function render($view, $data = []) {
        echo $this->renderView($view, $data);
    }

    protected function renderView($view, $data = []): string
    {
        extract($data);
        ob_start();
        require __DIR__ . '/../Views/' . $view . '.php';
        return ob_get_clean();
    }
}
