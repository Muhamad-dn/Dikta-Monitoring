<?php

namespace App\Http\Controllers;

use App\Models\DeviceHistory;
use App\Models\WorkOrderEvidence;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    public function evidence(WorkOrderEvidence $evidence)
    {
        return $this->servePhoto($evidence->photo_path);
    }

    public function history(DeviceHistory $history)
    {
        return $this->servePhoto($history->photo_path);
    }

    protected function servePhoto(?string $photoPath)
    {
        if (!$photoPath) {
            abort(404);
        }

        if (preg_match('/^data:([^;]+);base64,(.+)$/s', $photoPath, $matches)) {
            $mime = $matches[1] ?: 'image/jpeg';
            $bytes = base64_decode($matches[2]);

            if ($bytes === false) {
                abort(404);
            }

            return response($bytes, 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'public, max-age=31536000',
            ]);
        }

        if (str_starts_with($photoPath, 'http://') || str_starts_with($photoPath, 'https://')) {
            return redirect()->away($photoPath);
        }

        if (Storage::disk('public')->exists($photoPath)) {
            return response()->file(Storage::disk('public')->path($photoPath));
        }

        abort(404);
    }
}
