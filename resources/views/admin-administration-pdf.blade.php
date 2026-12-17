<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: "DejaVu Sans", sans-serif; color: #21172d; font-size: 10px; }
        h1 { margin: 0 0 8px; font-size: 20px; }
        p { margin: 0 0 20px; color: #62546e; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #241a31; color: #fff; text-align: left; font-size: 9px; }
        th, td { padding: 9px 7px; border-bottom: 1px solid #d9d1e0; }
        tr:nth-child(even) td { background: #f6f3f8; }
    </style>
</head>
<body>
    <h1>Administration</h1>
    <p>Nalozi — {{ $generatedAt->format('d.m.Y. H:i') }} (Beograd)</p>
    <table>
        <thead>
            <tr><th>Nalog</th><th>Email</th><th>Kompanija</th><th>Uloga</th><th>Status</th><th>Početak pristupa</th><th>Kraj pristupa</th></tr>
        </thead>
        <tbody>
            @foreach ($users as $user)
                <tr>
                    <td>{{ $user->name }}</td>
                    <td>{{ $user->email }}</td>
                    <td>{{ $user->company?->name }}</td>
                    <td>{{ $user->roleLabel() }}</td>
                    <td>{{ $user->invitation_pending ? 'Pozvan' : ($user->canAccessNow() && in_array($user->id, $activeUserIds) ? 'Aktivan' : 'Neaktivan') }}</td>
                    <td>{{ $user->permission_starts_at?->timezone('Europe/Belgrade')->format('d.m.Y. H:i') ?: '—' }}</td>
                    <td>{{ $user->permission_ends_at?->timezone('Europe/Belgrade')->format('d.m.Y. H:i') ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
