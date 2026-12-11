<?php

declare(strict_types=1);

namespace App\Http\Controllers\Verification;

use App\Models\User;
use App\Models\VerificationDocument;
use App\Services\Verification\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class VerificationDocumentController
{
    public function download(
        Request $request,
        VerificationDocument $document,
        VerificationService $verificationService,
    ): StreamedResponse {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        $document->loadMissing('request.farm');
        Gate::forUser($user)->authorize('download', $document);

        $download = $verificationService->prepareDownload($user, $document, $request->ip());

        return Storage::disk($download->disk)->download(
            $download->storagePath,
            $download->downloadFileName,
            [
                'Content-Type' => $download->mimeType,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }
}
