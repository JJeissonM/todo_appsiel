<?php

namespace App\Http\Controllers\web;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CmsMediaController extends Controller
{
    public function show($filename)
    {
        if (!preg_match('/^[A-Za-z0-9]{40}\.(png|jpg|jpeg|gif|webp|ico)$/', $filename)) abort(404);
        $path = storage_path('app/cms-media/' . $filename);
        if (!is_file($path) || !is_readable($path)) abort(404);
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', (new \finfo(FILEINFO_MIME_TYPE))->file($path));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setContentDisposition('inline');
        return $response;
    }
}
