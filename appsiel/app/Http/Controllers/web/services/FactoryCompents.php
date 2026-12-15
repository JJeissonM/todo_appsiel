<?php

namespace App\Http\Controllers\web\services;

use App\PaginaWeb\Services\SectionCatalog;

class FactoryCompents
{
    private $section;
    private $widget;

    public function __construct($section, $widget)
    {
        $this->section = $section;
        $this->widget = $widget;
    }

    public function __invoke()
    {
        return app(SectionCatalog::class)->make($this->section, $this->widget);
    }
}
