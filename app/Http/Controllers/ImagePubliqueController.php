<?php

namespace App\Http\Controllers;

use App\Support\ImagePublique;
use Illuminate\Support\Facades\Storage;

class ImagePubliqueController extends Controller
{
    public function __invoke(string $chemin)
    {
        abort_unless(ImagePublique::cheminValide($chemin) && Storage::disk('public')->exists($chemin), 404);
        abort_unless(in_array(Storage::disk('public')->mimeType($chemin), ImagePublique::MIMES, true), 404);

        return Storage::disk('public')->response($chemin, null, ['X-Content-Type-Options' => 'nosniff']);
    }
}
