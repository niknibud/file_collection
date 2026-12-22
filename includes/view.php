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
        extract($this->data);

        // Сначала рендерим view
        ob_start();
        require $this->baseDir . "/{$view}.php";
        $content = ob_get_clean();

        // Затем рендерим layout с контентом
        require $this->baseDir . "/{$this->layout}.php";
    }

    /**
     * Вставить partial (частичный шаблон)
     */
    public function partial(string $name, array $data = []): string
    {
        extract($data);
        ob_start();
        require $this->baseDir . "/partials/{$name}.php";
        return ob_get_clean();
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
