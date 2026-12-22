<?php
/**
 * Простой шаблонизатор
 *
 * render('view', $data) — рендерит view в рамках layout
 * partial('name', $data) — вставка частичного шаблона
 */

class View
{
    private string $baseDir;
    private array $data = [];
    private ?string $layout = 'layout';

    public function __construct(string $baseDir = __DIR__ . '/../templates')
    {
        $this->baseDir = $baseDir;
    }

    /**
     * Рендерит страницу с layout
     */
    public function render(string $view, array $data = [], ?string $layout = null): void
    {
        $this->data = $data;
        $this->layout = $layout ?? $this->layout;

        // Извлекаем переменные в локальную область видимости
        extract($this->data, EXTR_SKIP);

        // Сначала рендерим view (не перезаписываем переданный $content)
        ob_start();
        try {
            require $this->baseDir . "/{$view}.php";
        } finally {
            $viewContent = ob_get_clean();
        }
        $content = $content ?? $viewContent;

        // Затем рендерим layout с контентом
        require $this->baseDir . "/{$this->layout}.php";
    }

    /**
     * Вставить partial (частичный шаблон)
     */
    public function partial(string $name, array $data = []): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $this->baseDir . "/partials/{$name}.php";
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /**
     * Установить layout
     */
    public function setLayout(?string $layout): self
    {
        $this->layout = $layout;
        return $this;
    }
}
