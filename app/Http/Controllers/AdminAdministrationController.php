<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAdministrationController extends Controller
{
    public function index(): View
    {
        $sections = OperatorWorkspaceController::sections();
        $activeSince = now()->subMinutes(config('session.lifetime'))->timestamp;
        $activeUserIds = DB::table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')
            ->where('last_activity', '>=', $activeSince)
            ->distinct()
            ->pluck('user_id')
            ->all();

        return view('admin-administration', [
            'section' => 'administration',
            'sections' => $sections,
            'current' => $sections['administration'],
            'users' => User::query()->orderBy('name')->orderBy('id')->get([
                'id', 'name', 'first_name', 'last_name', 'email', 'role', 'company_id',
                'permission_starts_at', 'permission_ends_at', 'invitation_pending',
            ]),
            'companies' => Company::query()->orderBy('name')->get(['id', 'name']),
            'activeUserIds' => $activeUserIds,
        ]);
    }

    public function export(): Response
    {
        $activeSince = now()->subMinutes(config('session.lifetime'))->timestamp;
        $activeUserIds = DB::table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')
            ->where('last_activity', '>=', $activeSince)
            ->distinct()
            ->pluck('user_id')
            ->all();

        $users = User::query()->with('company:id,name')->orderBy('name')->orderBy('id')->get();
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('admin-administration-pdf', [
            'users' => $users,
            'activeUserIds' => $activeUserIds,
            'generatedAt' => now()->timezone('Europe/Belgrade'),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="administration-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }
}
