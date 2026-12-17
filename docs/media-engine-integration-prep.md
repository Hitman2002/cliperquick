# Clipper → Media Engine: tehnički inventar i priprema

Stanje pregledano 16.12.2026. Osnova je commit `ec8082d` na grani `media-engine-integration-prep`. Oznaka **lokalno** znači da je funkcija viđena samo u nezavršenim izmenama glavnog checkouta i nije deo ove grane. Nisu vršene produkcione provere; primeri su anonimni, sintetički primeri izvedeni iz koda, a ne uzorci sa servera.

## Događaji, takmičenja i kanali

- `Event` (`app/Models/Event.php`, tabela `events`) predstavlja utakmicu/događaj. `competition`, `home_team`, `away_team`, `sport`, `status`, `kickoff_at` su polja događaja; nema posebnih modela/tabela za utakmicu ili takmičenje. Lokalni ID je `events.id`. Sportski spoljašnji ID-jevi su `competition_api_id`, `home_club_api_id`, `away_club_api_id` i jedinstveni `streamcut_sport_event_id` (`sr:sport_event:<broj>`).
- `Stream` (`app/Models/Stream.php`, tabela `streams`) ima `id`, `user_id`, `name`, `protocol` (`hls|rtsp|rtmp|srt`) i `url`. Nema posebnog modela kanala, statusa kanala ni rezervacije. `Event.stream_id` označava HLS izvor, `Event.streamcut_stream_id` SRT izvor, `Event.streamcut_source_path` SRT path, a `Event.stream_url` je URL za player. Oba FK su nullable i `nullOnDelete`.
- Dodela je kroz `OperatorEventController::store/update` i `AdminEventController::updateStream/updateStreamcut`. SRT path se čita iz `streamid=publish:<path>` ili `read:<path>`, odnosno unosi posebno. Za SRT izvor `stream_url` se postavlja na `<preview_base_url>/<path>/index.m3u8`. Mimir callback (`MimirStreamController`) vodi zasebnu tabelu `mimir_streams` (`mimir_id` unique, `url`, `playlist_url`, `event_start`) i može da bude izvor događaja.
- U osnovnoj grani nema automatske rezervacije/oslobađanja kanala niti DB ograničenja koje sprečava da više događaja koristi isti `stream_id` ili `streamcut_stream_id`. Zato je istovremenost poslovno nedefinisana. **Lokalno:** `SrtPortAutoRelease` bira poslednji događaj po SRT streamu i oslobađa port tek posle završenog Streamcut job-a, prestanka signala i 15 minuta nepromenjene preview liste; prethodno zaustavlja aktivni arhiv i čeka dovršen Storage Box sync. To nije opšte pravilo dodele kanala.

Relevantne migracije: `2026_10_31_234825_create_events_table.php`, `2026_11_01_150450_create_streams_table.php`, `2026_11_01_153631_add_stream_id_to_events_table.php`, `2026_11_01_162354_add_streamcut_stream_id_to_events_table.php`, `2026_11_01_121321_create_streamcut_inbox_tables.php`, `2026_11_03_000000_create_mimir_streams_table.php`, kao i naredne `add_*_to_events_table.php` i `add_playlist_url_to_mimir_streams_table.php`. Osnovna šema čuva pojedinačne veze, ne sesije snimanja.

## Streaming

- Lokalni preview startuje komanda `streamcut:preview-stream {stream}` (`app/Console/Commands/PreviewSrtStream.php`), uz `--low-bandwidth` i `--full-match-dvr`. FFmpeg čita `Stream.url`, piše `public/live-preview/<path>/index.m3u8` i `segment_%06d.ts`; restartuje se posle izlaza ili 30 sekundi bez ažuriranja liste, sa pauzom od 5 sekundi. Standardni prozor je `STREAMCUT_DVR_WINDOW_MINUTES` (podrazumevano 10 min), `hls_list_size = minutes × 30`, segment cilj 2 s, `delete_segments+program_date_time+append_list+discont_start+omit_endlist`. Sa `--full-match-dvr` lista je neograničena i segmenti se ne brišu. `--low-bandwidth` pravi 720p H.264 NVENC preview i originalnu kopiju u `storage/app/private/stream-originals/<path>`; inače se video/audio kopiraju.
- `StartDueStreamcutJobs` se izvršava svake minute, zaključava događaj preko cache lock-a i `StreamcutJobStarter` šalje `POST <STREAMCUT_ENGINE_BASE_URL>/jobs` sa bearer tokenom i callback URL-om. Uspeh je HTTP 202 + `jobId` od 16 hex znakova; ID se čuva u `events.streamcut_start_job_id`. Ne postoji ekvivalentan stop/restart endpoint za Streamcut posao u pregledanom kodu. Streamcut je spoljašnji servis za obradu klipova, različit od novog Media Engine-a.
- **Lokalno:** `SrtPortMonitor::FEEDS` mapira UDP 10020–10027 redom na `m-aux-tou`, `m-hsv-s04`, `m-udi-fro`, `m-elc-sev`, `m-bou-plz`, `el-pan-oly`, `el-vir-mta`, `el-par-bar`. Režimi su `plain`, `streamid`, `closed` preko `/usr/local/sbin/cliper-srt-port-control`. MediaMTX status se čita na lokalnom `127.0.0.1:9997/v3/paths/list`. Ovo je hardkodirana lista lokalnog razvoja, ne potvrda aktuelne produkcione konfiguracije. Caller/listener smer, autentikacija i stvarni portovi moraju se potvrditi na relay konfiguraciji pre migracije; samo `Stream.url` sadrži klijentski SRT URL.
- Web rute: `POST /operator/streams`, `POST/PATCH /operator/events`, `PATCH /admin/events/{event}/stream`, `PATCH /admin/events/{event}/streamcut`, `POST /operator/events/{event}/streamcut-kickoff`; JSON API: `POST /api/events/{event}/streamcut` i `POST /api/mimir_stream`. **Lokalno:** `GET /operator/srt-monitor/status`, `POST /operator/srt-monitor/{port}/mode`, `/archive/start`, `/archive/stop`, i archive playlist/segment GET rute u `routes/web.php`. To su web rute sa sesijom/ulogom, ne javni REST API za novi servis.

Anonimni postojeći izlazni zahtev za Streamcut (nije Media Engine ugovor):

~~~json
{"sources":[{"itemId":"42","title":"Home - Away","stream":"srt://relay.example.test:10020?streamid=read:match-a"}],"match":{"mode":"live","sportEventId":"sr:sport_event:123"},"time":{"utc":true},"callback":{"url":"https://clipper.example.test/api/events/42/streamcut"}}
~~~

Odgovor za uspešan start: HTTP 202 `{"jobId":"0123456789abcdef"}`. Mimir ulaz (postojeći): `{"ID":"recording-42","URL":null,"Segments":[{"id":0,"url":"https://media.example.test/segment_000000.ts"}],"event_start":"2026-12-16T18:00:00.000Z"}` → HTTP 202 `{"received":true,"ID":"recording-42","playlist_url":"https://clipper.example.test/live-preview/mimir-<hash>/index.m3u8","added":1,"total":1}`. Callback prihvata segment po segment dok snimanje traje; završni `status:"completed"` dodaje `#EXT-X-ENDLIST`.

## DVR i snimanje

- U osnovnoj grani `Event::recordingPath()` daje `event-recordings/<event-id>.mp4` na Laravel `local` disku, a `GET /operator/events/{event}/recording.mp4` ga služi prijavljenom operateru. Nema jasne start/stop komande za taj MP4 u commit-u; pripadajući mehanizam ne treba pretpostaviti iz same putanje. `first_half_mp4_url` i `second_half_mp4_url` su alternativni URL izvori.
- Mimir TS ingest (`MimirSegmentPlaylist`) piše `public/live-preview/mimir-<24 hex SHA256 ID>/index.m3u8`, `segment_%06d.ts`, `segments.json`. Prihvata uzastopne numeričke segmente, odbija promenu URL-a postojećeg segmenta, prazninu u nizu i nove segmente posle završetka. Playlist je tipa `EVENT`, sa `PROGRAM-DATE-TIME`, opcionim `DISCONTINUITY` kada PTS razmak pređe 1 s, i `ENDLIST` samo po završetku. Pre anchor-a UTC vreme je procena iz vremena prijema; `event_start` može da ga uskladi kada postoji segment 0.
- **Lokalno:** `SrtDvrManager::start/stop` preko systemd jedinice `cliperquick-srt-archive@<port>.service`; `RecordSrtPort` koristi FFmpeg copy u `storage/app/private/srt-archives/<port>/<UUID>/index.m3u8` i `segment_%06d.ts`, `metadata.json` i `active.json` po portu. Dostupni preview segmenti se pri startu kopiraju/linkuju kao `seed-index.m3u8` i `segment_seed_%06d.ts`; kompozitna playlist ostaje čitljiva tokom snimanja i završava `ENDLIST` na stop. `SrtDvrStorageBox`/`SyncSrtDvr` prenose fajlove za izabranu destinaciju, bez brisanja lokalne kopije. Web playlist ruta prepisuje relativne nazive segmenata u autorizovane rute. Nema FK veze te sesije sa `Event` i nema pravila retencije/brisanja arhiva u pregledanom kodu.
- **Lokalno ograničenje:** `RecordSrtPort` pokreće jedan FFmpeg proces; ponovno povezivanje je povereno systemd konfiguraciji. `append_list+discont_start` označava ponovni početak, ali ne garantuje kontinuitet PTS. `seed` i live lista se spajaju uz `DISCONTINUITY`. Aktivna playlist može rasti i može biti privremeno nedostupna tokom prekida. Storage Box sync kasni za lokalnim fajlovima.

Sintetička lokalna Live HLS lista (rolling preview):

~~~m3u8
#EXTM3U
#EXT-X-VERSION:3
#EXT-X-TARGETDURATION:2
#EXT-X-MEDIA-SEQUENCE:1234
#EXT-X-DISCONTINUITY
#EXT-X-PROGRAM-DATE-TIME:2026-12-16T18:00:00.000Z
#EXTINF:2.000,
segment_001234.ts
~~~

Sintetička kompozitna DVR lista tokom aktivnog snimanja (**lokalno**, bez `ENDLIST`):

~~~m3u8
#EXTM3U
#EXT-X-VERSION:3
#EXT-X-TARGETDURATION:2
#EXT-X-MEDIA-SEQUENCE:0
#EXT-X-PLAYLIST-TYPE:EVENT
#EXT-X-PROGRAM-DATE-TIME:2026-12-16T17:59:58.000Z
#EXTINF:2.000,
segment_seed_000000.ts
#EXT-X-DISCONTINUITY
#EXT-X-PROGRAM-DATE-TIME:2026-12-16T18:00:00.000Z
#EXTINF:2.000,
segment_001234.ts
~~~

Primer završene sesije: isti sadržaj uz `metadata.json` `{"id":"00000000-0000-4000-8000-000000000042","port":10020,"title":"Primer","destination":"local","started_at":"2026-12-16T17:59:58Z","stopped_at":"2026-12-16T20:01:00Z"}` i završni red `#EXT-X-ENDLIST`. Svi URL-ovi i ID-jevi ovde su primeri.

## Player, editor i eksport

- `resources/js/hls-video.js` učitava **hls.js 1.7.3** sa CDN-a, uključuje worker i ograničen buffer; fallback je nativni HLS ako ga browser podržava. MP4 ide direktno u `<video>`. Podržani kodeci zavise od browsera i stvarnog toka: kod garantuje H.264/yuv420p samo za 720p transkodirani preview; ostali putevi su FFmpeg stream copy, pa nema globalne garancije za H.265/AV1/VP9 ni audio kodek. To treba proveriti uz uzorke Media Engine-a na ciljnim browserima.
- `resources/js/event-editor.js` koristi `video.seekable` za granice i `video.currentTime` za seek, pomeranje od 5 s i finu komandu od 1/50 s. `mediaPlayingDate()` koristi `hls.playingDate`, uz rezervni obračun preko početnog vremena i `currentTime`. Editor čuva početak/kraj u ms, UTC epoch kraja i izvor URL; `OperatorEventController::storeClip` validira izvor i pravi klip. `StreamcutStreamClock` mapira UTC kadar na lokalni TS koristeći `PROGRAM-DATE-TIME` i `ffprobe format=start_time`; odbija kadar koji je ispao iz DVR prozora. `ClipArchiveService` bira lokalne TS segmente, remuxuje i seče FFmpeg-om, ili seče MP4, pa čuva privremeni `approved-clips/<event-id>/...`; `FinalHighlightStorage` objavljuje finalni klip na Storage Box. `ArchiveManualClip`, `ArchiveStreamcutContext`, `RecoverStreamcutHighlight` i `DeleteReplacedClipMedia` su povezani job-ovi.
- Ranije snimljeni delovi su tokom aktivne Mimir i **lokalno** SRT DVR sesije čitljivi kao HLS. Međutim, postojeći editor trenutno bira `Event.stream_url`/MP4 izvore; lokalna SRT archive playlist nije automatski povezana sa događajem i nije dokazano da `ClipArchiveService` ume da seče iz nje. To je glavni integracioni jaz.
- Poznata ograničenja iz koda: rolling preview briše stare segmente; reconnect uvodi diskontinuitet; `playingDate` i procenjeni UTC anchor mogu odstupati; `StreamcutStreamClock` zavisi od lokalnog fajla i host/path identiteta; FFmpeg copy rez je ograničen keyframe-ovima; live seekable prozor se menja; nema stabilne sesijske veze DVR ↔ događaj ni potvrđene retencije. Potrebni su testovi za diskontinuitet, seek, UTC mapiranje i clip export iz aktivne sesije.

## Postojeći tok

~~~mermaid
flowchart LR
  Source[SRT izvor] --> Relay[SRT relay / MediaMTX]
  Relay --> Preview[FFmpeg preview]
  Preview --> Live[public/live-preview HLS]
  Live --> Player[hls.js / editor]
  Event[Event + Stream u Laravel bazi] --> Live
  Event --> Starter[StartDueStreamcutJobs]
  Relay --> Streamcut[Streamcut jobs API]
  Starter --> Streamcut
  Streamcut --> Callback[Callback + highlights]
  Callback --> Clips[ClipArchiveService / jobovi]
  Player --> Clips
  Clips --> Final[FinalHighlightStorage]
  Relay -. lokalno .-> DVR[SrtDvrManager + FFmpeg arhiv]
  DVR -. lokalno .-> Archive[Autorizovana DVR playlist]
~~~

## Predlog granice buduće integracije

`MediaEngineClient` treba da bude zaseban izlazni Laravel servis iza interfejsa; nijedan postojeći controller/job se ne preusmerava dok REST ugovor i stvarni aktivni DVR nisu verifikovani. Interfejs na nivou domena: `channels()`, `channel(id)`, `status(id)`, `health()`, `startChannel(id, operationKey)`, `stopChannel(...)`, `restartChannel(...)`, `startRecording(channelId, eventId, operationKey)`, `stopRecording(sessionId, operationKey)`, `recording(sessionId)`, `livePlaylist(channelId)`, `dvrPlaylist(sessionId)`. Nazivi su predlog PHP metode, **nisu** tvrdnja o REST endpoint-ima.

Traženi odgovor po operaciji: stanje (`pending|running|succeeded|failed`), `operation_id`, `channel_id`, opciono `recording_session_id`, vreme promene i bezbedna šifra greške. Clipper treba da sačuva vezu `event_id ↔ channel_id ↔ recording_session_id`, spoljašnje operation ID-jeve i idempotency ključ u zasebnoj migraciji tek po dogovoru ugovora. Jedna aktivna sesija po dodeljenom kanalu, atomarna rezervacija i proveravanje preklapanja događaja treba da budu poslovna pravila Clipper-a; Media Engine treba da potvrdi stvarni status kanala. Za start/stop/restart koristiti stabilan ključ po nameri, lokalni lock i zapis operacije, bez automatskog ponavljanja nepoznatog ishoda dok status nije razrešen. Timeouts, 5xx i nedostupnost treba da vrate eksplicitno `unknown/pending`, ne pretpostavljen uspeh ili neuspeh. Ne upisivati token/ceo URL u log.

Ključni prihvatni uslov za budući API: **stabilan DVR HLS URL i već dovršeni TS segmenti dostupni tokom aktivnog snimanja**, sa `PROGRAM-DATE-TIME`, pravilnim `DISCONTINUITY`, predvidivim `MEDIA-SEQUENCE`, bez `ENDLIST` do stop, te jasno definisanim trajanjem pristupa i zaštitom. Potrebno je dogovoriti: autentikaciju playera i FFmpeg pristupa, CORS, kodeke, retenciju, ponašanje nakon reconnect-a, odnos UTC i PTS, identitet sesije, idempotency/async status i signed URL rok. Do tada se ovaj ugovor može razvijati samo kroz mock provider i zasebne razvojne testove sa sintetičkim playlistama; nijedan pretpostavljeni Media Engine endpoint nije kodiran kao konačan.
