<?php

namespace App\PaginaWeb\Services;

class SectionPreviewService
{
    public function store($section, $file)
    {
        if (!$file) return '';
        $name = str_random(40) . '.' . strtolower($file->guessExtension());
        $directory = storage_path('app/cms-media');
        if (!is_dir($directory)) mkdir($directory, 0755, true);
        $file->move($directory, $name);
        try {
            $section->preview = 'cms-media/' . $name;
            $section->save();
        } catch (\Exception $e) {
            unlink($directory . '/' . $name);
            throw $e;
        }
        // Las vistas previas antiguas pueden ser recursos compartidos con otras secciones.
        return $name;
    }
}
