<?php

namespace App\Http\Controllers;

use App\Services\Operations\PayloadArchiveService;
use App\Support\ApiResponse;

class AdminArchiveController extends Controller
{
    public function status(PayloadArchiveService $archive)
    {
        return ApiResponse::success($archive->status());
    }
}
