# CliperQuick

Laravel aplikacija za događaje, prijem video izvora, operatersko označavanje i arhivu odobrenih klipova.

## Lokalno pokretanje

Potrebni su PHP 8.3+, Composer, Node.js i npm. Iz korena projekta:

```powershell
composer install
npm install
Copy-Item .env.example .env
php artisan key:generate
New-Item database/database.sqlite -ItemType File -ErrorAction SilentlyContinue
php artisan migrate
npm run build
php artisan serve
```

Otvorite `http://localhost:8000/login`. Lokalni `.env`, SQLite baza, logovi, preuzeti video segmenti i izgrađeni frontend nisu deo repozitorijuma. Pre korišćenja integracija podesite odgovarajuće promenljive u `.env`.

Za obradu ručno označenih klipova u pozadini pokrenite jednom posle svakog startovanja računara:

```powershell
.\scripts\start-clip-worker.ps1
```

Proces radi u pozadini, a izlaz i greške su u `storage/logs/clip-worker.log` i `storage/logs/clip-worker-error.log`. Na serveru pokrenite stalni worker komandom `php artisan queue:work clip_processing --queue=clips --sleep=1 --timeout=1850 --tries=1`.

## Mimir video izvori

`POST /api/mimir_stream` prima `ID`, `URL` (MP4 ili `null`) i `Segments` (niz TS segmenata). Opcioni `event_start` je UTC vreme prvog kadra segmenta sa ID 0, u formatu `2026-11-03T14:30:00.000Z`. Ista vrednost može da se pošalje uz svaku narednu grupu segmenata za isti `ID`; promena već sačuvane vrednosti vraća HTTP 409.

```json
{
  "ID": "recording-123",
  "URL": null,
  "event_start": "2026-11-03T14:30:00.000Z",
  "Segments": [
    { "id": 0, "url": "https://example.com/0.ts" },
    { "id": 1, "url": "https://example.com/1.ts" }
  ]
}
```

Nove grupe dopunjuju HLS listu za isti `ID`. Odgovor je HTTP 202 sa adresom liste kada su segmenti prihvaćeni. Prijem se beleži u `storage/logs/laravel.log`. Endpoint je javno dostupan kada je aplikacija izložena na mreži, pa ograničite pristup na nivou mreže pre produkcione upotrebe.

## Dodatno

- `docs/streamcut-callback.md` opisuje Streamcut povratne poruke.
- `docs/srt-preview.md` opisuje lokalni pregled SRT prenosa.
- `scripts/` sadrži lokalne pomoćne skripte za prijem i tunel.
