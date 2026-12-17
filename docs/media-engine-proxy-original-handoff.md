# Za Media Engine tim — proxy/original integracioni paket

Pripremljeno 17.12.2026. za zajednički dogovor; ovo nije konačni REST ugovor. Izvor je Clipper razvojna grana `media-engine-integration-prep`, početni [inventar](media-engine-integration-prep.md) i [evidencija rada](media-engine-integration-tracker.md). Nema produkcionih tajni niti stvarnih snimaka.

## Šta možemo potvrditi odmah

1. **Četiri logička izvora po kanalu i sesiji su zahtev:** Original Live, Proxy Live, Original DVR, Proxy DVR. Operatorov browser koristi samo Proxy Live/Proxy DVR. Clipper-ov finalni rez i eksport koriste Original DVR. Kanal se može ponovo dodeliti, ali DVR sesija mora trajno da označava konkretnu utakmicu.
2. **Trenutni Clipper proxy profil** u `app/Console/Commands/PreviewSrtStream.php` (`--low-bandwidth`): visina 720 px, širina proporcionalno zaokružena na paran broj; H.264 NVENC, preset `p4`, `yuv420p`, ciljni/maksimalni bitrate `3500k`, buffer `7000k`, GOP `100`, scenecut isključen. FPS nije fiksiran u komandi. Audio se kopira. Originalni paralelni HLS izlaz kopira prvi video stream i sve audio streamove koje FFmpeg mapira preko `0:a?`; stvarni broj sačuvanih traka treba proveriti na uzorcima.
3. **Postojeće poravnanje** u `app/Services/ClipArchiveService.php`: `alignPreviewTime()` nalazi proxy segment po UTC `PROGRAM-DATE-TIME`, zatim u obližnjem originalnom segmentu preko `ffprobe` poredi hash audio paketa i PTS. Potrebna su najmanje tri podudaranja sa varijacijom ispod 40 ms. Koristi se prvi audio stream za poravnanje, a `archive()` poravnava vreme kraja i oduzima trajanje klipa. `archiveInterval()` radi direktno sa zadatim UTC intervalom. To nije još dokaz preciznosti oba kraja pri stvarno različitim proxy/original keyframeovima.
4. **Postojeći eksport** bira lokalne HLS segmente, remuxuje i seče FFmpeg-om. Uobičajen izlaz koristi stream copy, pa preciznost početka/kraja zavisi od keyframeova. Postojeći `tests/Feature/ClipArchiveCopyTest.php` pokriva kopiranje originalnih paketa i jedan pomeren `PROGRAM-DATE-TIME` slučaj, ali ne simulira pun proxy transcode sa različitim GOP-om i FPS-om, više audio traka ili reconnect.
5. **Postojeći editor** koristi `hls.js`/nativni HLS, `playingDate` ili browser start date za UTC anchor. Korak za navodno jedan frejm je fiksiran na 1/50 s. Zato se „frame accurate” ponašanje mora meriti pri različitim FPS vrednostima; ne možemo ga sada garantovati.
6. **Stanje pregledane Media Engine grane:** lokalna `feature/local-media-pipeline` sadrži predloženi `docs/api-contract.md` (`/api/v1`, asinhrone operacije, `Idempotency-Key`, `If-Match`, channel/assignment/session model), ali ga sam dokument označava kao neimplementiran. Lokalni pipeline daje preview, bez DVR sesija; nema pronađenog OpenAPI fajla u toj grani. Molimo tim da potvrdi noviju granu ili ugovor koji je spreman za integraciju.

## Potrebno dogovoriti pre povezivanja

| Oblast | Predlog ugovora koji nam treba |
| --- | --- |
| Identitet | Stabilni `channel_id`, `assignment_id`, `recording_session_id`, `operation_id`; sesija ostaje dostupna posle oslobađanja kanala. |
| Izvori | Jasno tipizirana četiri URL-a ili endpoint-a sa statusom dostupnosti; posebno ograničiti originalni Live. Ne koristiti pretpostavljene rute. |
| Vreme | Jedan stabilan UTC referentni trenutak po sesiji, precizno `PROGRAM-DATE-TIME`, PTS/DTS značenje, diskontinuiteti, `MEDIA-SEQUENCE` i odnos proxy/original segmenta. |
| Aktivni DVR | Već završeni segmenti čitljivi tokom snimanja; pravilo kada je segment kompletan, ponašanje liste bez `ENDLIST`, posle stop-a sa `ENDLIST`, nedostajući segmenti i retencija. |
| Medijski profil | Stvarni/garantovani FPS, kodeci, rezolucija, bitrate, GOP/keyframe strategija, audio broj i mapiranje traka. |
| Pristup | Odvojena autentikacija Laravel REST klijenta, operatorskog HLS playera i FFmpeg čitača originalnog DVR-a; obnavljanje kratkotrajnih URL-ova bez izlaganja admin tokena browseru. |
| Greške | HTTP 202 znači prihvaćen zahtev, ne uspeh; operation polling, idempotentnost i `unknown/unreliable/quarantined` stanja. |
| Eksport | Clipper preuzima samo potrebne završene Original DVR segmente, bez blokiranja snimanja; Media Engine ne seče operatorske klipove. |

## Predlog zajedničkog probnog scenarija

Na sintetičkom kanalu pokrenuti Proxy Live i Original Live, zatim Proxy DVR i Original DVR iste sesije. Dok snimanje traje, u proxy playeru označiti interval iz ranijeg dela, preko UTC i sesijskog ID-ja naći odgovarajući originalni opseg, preuzeti samo završene originalne segmente i eksportovati klip. Izmeriti odstupanje **prvog i poslednjeg kadra** u kadrovima pri 25, 30, 50 i 59,94 FPS, proveriti sve audio trake i A/V sinhronizaciju. Ponoviti kroz prekid izvora, različite keyframe pozicije i segment na granici dostupnosti. Ciljnu dozvoljenu grešku treba da potvrdi operativni/product tim pre ocene uspeha.

Ovaj paket možemo poslati odmah kao polazne činjenice i pitanja. Implementaciju Clipper klijenta i adaptera radimo mockovima dok pravi Media Engine Live/DVR ugovor ne bude praktično proveren.
