# Pregled SRT prenosa

Za event je dovoljan jedan SRT stream sa `streamid=publish:<putanja>` ili `streamid=read:<putanja>`. Izbor tog streama u formi eventa automatski povezuje lokalni HLS URL za pregledač; nije potreban drugi zapis streama.

Ako SRT adresa koristi `streamid=read:<putanja>`, lokalna konverzija može direktno da čita taj izvor bez SSH tunela:

```powershell
php artisan streamcut:preview-stream <ID streama>
```

Komanda ostaje pokrenuta dok gledate prenos i ponovo se povezuje ako se signal prekine.

Na računaru na kom radi Laravel aplikacija pokrenite:

```powershell
powershell -ExecutionPolicy Bypass -File ".\watch-srt-streams.ps1"
```

Unesite SSH lozinku u otvorenom prozoru i ostavite prozor uključen. Skripta održava jedan tunel do MediaMTX servera, pokreće FFmpeg za SRT putanje aktivnih evenata i pravi HLS u `public/live-preview/<putanja>/index.m3u8`. Nove evente prepoznaje bez ponovnog pokretanja. Skripta pokreće i Laravel scheduler i radnika za obradu callback klipova.

DVR prozor se podešava u `.env` preko `STREAMCUT_DVR_WINDOW_MINUTES=10`. Na primer, za 30 minuta upišite `STREAMCUT_DVR_WINDOW_MINUTES=30`. Podešavanje određuje broj HLS segmenata na listi (cilj je segment od 2 sekunde), pa stvarno trajanje može malo da varira sa razmakom ključnih kadrova. Posle izmene ponovo pokrenite aktivnu konverziju; duži prozor troši više prostora na disku.

Scheduler šalje `POST /jobs` kolegi kada nastupi zakazano vreme eventa. SRT signal može da bude dostupan i ranije; to ne pokreće posao pre vremena. Lokalna SRT→HLS konverzija služi za pregled videa u aplikaciji.

Pregled koristi HLS URL izveden iz SRT putanje. Ako aplikacija nije dostupna na `http://127.0.0.1:8000`, podesite `STREAMCUT_PREVIEW_BASE_URL` u `.env` i prosledite odgovarajući `-AppUrl` skripti. Konverzija ne može raditi ako SRT feed još nije objavljen ili SSH tunel nije aktivan.
