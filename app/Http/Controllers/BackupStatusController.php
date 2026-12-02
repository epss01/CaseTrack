<?php

namespace App\Http\Controllers;

use App\Services\BackupStatusReader;
use Illuminate\View\View;

class BackupStatusController extends Controller
{
    public function __invoke(BackupStatusReader $reader): View
    {
        return view('admin.backup-status', ['backup' => $reader->read()]);
    }
}
