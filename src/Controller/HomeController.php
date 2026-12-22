<?php

declare(strict_types=1);

namespace App\Controller;

final class HomeController extends AbstractController
{
    public function handle(): void
    {
        $this->render('home', [
            'pageTitle'   => 'File Collection',
            'currentPage' => '',
        ]);
    }
}
