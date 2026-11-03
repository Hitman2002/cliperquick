# Pregled SRT prenosa

Za event je dovoljan jedan SRT stream sa `streamid=publish:<putanja>` ili `streamid=read:<putanja>`. Izbor tog streama u formi eventa automatski povezuje lokalni HLS URL za pregledač; nije potreban drugi zapis streama.

Ako SRT adresa koristi `streamid=read:<putanja>`, lokalna konverzija može direktno da čita taj izvor bez SSH tunela:

```powershell
php artisan streamcut:preview-stream <ID streama>
```

Komanda ostaje pokrenuta dok gledate prenos i ponovo se povezuje ako se signal prekine.

Sportradar ID nije potreban za SRT→HLS pregled ni za ručno označavanje i odobravanje klipa. Operater bira SRT izvor u eventu, otvara event i postavlja IN/OUT na vremenskoj liniji. Ako je izvor `read:`, komanda iznad mora da radi na računaru koji servira aplikaciju; stara `.m3u8` lista sama po sebi ne znači da je prenos trenutno aktivan.

Na računaru na kom radi Laravel aplikacija pokrenite:

```powershell
powershell -ExecutionPolicy Bypass -File ".\watch-srt-streams.ps1"
```

Unesite SSH lozinku u otvorenom prozoru i ostavite prozor uključen. Skripta održava jedan tunel do MediaMTX servera, pokreće FFmpeg za SRT putanje aktivnih evenata i pravi HLS u `public/live-preview/<putanja>/index.m3u8`. Nove evente prepoznaje bez ponovnog pokretanja. Skripta pokreće i Laravel scheduler i radnika za obradu callback klipova.

DVR prozor se podešava u `.env` preko `STREAMCUT_DVR_WINDOW_MINUTES=10`. Na primer, za 30 minuta upišite `STREAMCUT_DVR_WINDOW_MINUTES=30`. Podešavanje određuje broj HLS segmenata na listi (cilj je segment od 2 sekunde), pa stvarno trajanje može malo da varira sa razmakom ključnih kadrova. Posle izmene ponovo pokrenite aktivnu konverziju; duži prozor troši više prostora na disku.

Scheduler šalje `POST /jobs` kolegi kada nastupi zakazano UTC vreme eventa, i kada Sportradar ID nije unet. Tada se `sportEventId` izostavlja iz zahteva. Za to scheduler mora da radi (`php artisan schedule:work`). SRT signal može da bude dostupan i ranije; to ne pokreće posao pre vremena. Lokalna SRT→HLS konverzija služi za pregled i ručni rez u aplikaciji, nezavisno od odgovora Streamcut API-ja.

Pregled koristi HLS URL izveden iz SRT putanje. Ako aplikacija nije dostupna na `http://127.0.0.1:8000`, podesite `STREAMCUT_PREVIEW_BASE_URL` u `.env` i prosledite odgovarajući `-AppUrl` skripti. Konverzija ne može raditi dok SRT feed nije dostupan. SSH tunel je potreban samo za pregled preko RTSP putanje u `watch-srt-streams.ps1`; direktni `read:` izvor ga ne zahteva.
