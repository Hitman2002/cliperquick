# Media Engine integracija — evidencija rada

Poslednje ažuriranje: 17.12.2026. Radna grana: `media-engine-integration-prep`. Ovaj dokument je mesto za status, odluke, dokaze i sledeći korak. Ažurirati red pri svakoj završenoj celini; rezultat označiti kao **potvrđeno u kodu**, **izmereno u testu** ili **dogovoreno sa Media Engine timom**. Polazni inventar je u [media-engine-integration-prep.md](media-engine-integration-prep.md); paket za kolegu je u [media-engine-proxy-original-handoff.md](media-engine-proxy-original-handoff.md).

## Trenutni status

| Faza | Status | Sledeći konkretan korak | Kriterijum završetka |
| --- | --- | --- | --- |
| 0. Inventar Clipper-a | Stvarni upareni uzorak izmeren read-only | Proveriti drugi par sa više audio traka i prekidom signala | Jedna arhivirana sesija od 1.800 segmenata, početak/sredina/kraj bez produkcionih izmena |
| 1. Zajednički ugovor | Čeka Media Engine tim | Usaglasiti četiri logička izvora, identitet sesije, vremenske oznake i autentikaciju | Odobrena verzija ugovora sa primerima aktivnog i završenog DVR-a |
| 2. Izolovan PHP klijent | Mock i DI potvrđeni u kodu i testu | Pravi REST adapter tek posle potvrđenog ugovora | Idempotency replay, 202/accepted i nedostupnost testirani; produkcioni tok nije preusmeren |
| 3. Veza događaj–kanal–sesija | Potvrđeno u razvojnom kodu i SQLite testu | Dopuniti stanja sesije kada API ugovor bude poznat | Migracija i 3 testa potvrđuju zabranu dvostruke rezervacije i očuvanje stare sesije |
| 4. Proxy player | Browser test sa rastućim HLS potvrđen | Priključiti tek uz potvrđene proxy URL-ove i autorizaciju | Chrome/HLS.js: UTC seek starog dela tokom snimanja, playback preko PTS reset-a i povratak na Live; screenshots ispod |
| 5. Original DVR adapter | Lokalni prototip potvrđen; daljinski adapter čeka URL/auth ugovor | Dodati siguran remote fetch uz ograničenja kada Q1/Q3/Q6 budu jasni | Lokalni snapshot samo potrebnih završenih segmenata; odbija nebezbedan i nedovršen opseg |
| 6. Eksport i preciznost | Sintetički 0/0 test potvrđen, stvarni video izmeren | Potvrditi A/V sync i toleranciju na stvarnom paru sa dve audio trake | 25/30/50/59,94 FPS, dve originalne audio trake, različit GOP i stvarni PTS reset |
| 7. Predaja | Draft PR otvoren, završna integracija nije potvrđena | Remote adapter posle dogovora URL/auth; proveriti izolovani CI | Rezultati i Q1–Q8 u [draft PR #1](https://github.com/Hitman2002/cliperquick/pull/1); bez merge-a |
| 8. Clipper-2C paket | Legacy regresiona validacija završena | Ponoviti na Contract 2.0 paketu kada bude potvrđen | 14 segmenata i 1.065/1.065 proxy/original kadrova, dve audio trake, granice i praznine provereni |

## Potvrđeno i još nepotvrđeno

- **Potvrđeno u Clipper kodu:** `PreviewSrtStream` sa `--low-bandwidth` pravi proxy visine 720 px, H.264 NVENC (`p4`, `yuv420p`, `3500k`, max `3500k`, buffer `7000k`, GOP `100`, scenecut `0`). Nema prisilno zadat FPS. Paralelna originalna HLS grana koristi video/audio stream copy. Obe koriste cilj segmenta 2 s i `PROGRAM-DATE-TIME`.
- **Potvrđeno u Clipper kodu:** `ClipArchiveService::alignPreviewTime()` traži podudarne audio pakete između proxy i originala. Traži najmanje tri podudaranja, raspon offseta manji od 40 ms, originalni segment do 6 s od proxy segmenta. Metoda se poziva u `archive()` za kraj intervala; `archiveInterval()` ne poziva je. `segmentTiming()` čita samo prvi audio stream za poravnanje.
- **Potvrđeno u Clipper kodu:** editor korak nazvan pomeranje za kadar iznosi fiksnih 1/50 s. To nije dokaz preciznosti jednog kadra na izvoru od 25, 30 ili 59,94 FPS.
- **Potvrđeno u pregledanoj Media Engine grani `feature/local-media-pipeline`:** [predlog API ugovora](https://github.com/Hitman2002/kliper-media-engine/blob/feature/local-media-pipeline/docs/api-contract.md) je označen kao neimplementiran; lokalni media pipeline daje HLS preview, ali ne DVR sesiju. Ovaj nalaz ne opisuje nužno druge ili novije grane Media Engine-a.
- **Izmereno na jednom lokalnom proxy segmentu:** 1280×720, H.264, 25 FPS, jedan AAC audio stream; ukupni bitrate TS segmenta oko 2,82 Mb/s, audio oko 134 kb/s. Ovo nije uparen proxy/original uzorak i ne dokazuje opšti profil kanala.
- **Izmereno na stvarnom uparenom arhiviranom uzorku (read-only na serveru):** ista sesija, 1.800 segmenata i isti `MEDIA-SEQUENCE`; proxy je H.264 1280×720/50 FPS, oko 3,7–3,9 Mb/s, original H.264 1920×1080/50 FPS, oko 20,8–21,4 Mb/s. Oba imaju po jednu AAC traku, oko 255–261 kb/s. Stvarni drugi audio stream u ovom paru ne postoji.
- **Nije izmereno na stvarnom uparenom signalu:** A/V sinhronizacija sa dve audio trake, ponašanje kroz reconnect i preciznost finalnog reza na stvarnom materijalu.

### Stvarni arhivirani par: vremensko poravnanje

Uzorak je pregledan samo čitanjem manifestâ i po tri kratka segmenta na početku, sredini i kraju; mediji nisu kopirani sa produkcionog servera. UTC razlika `PROGRAM-DATE-TIME` proxy − original je stalno +205 ms. Po hash vrednosti istih AAC paketa, proxy PTS − original PTS je +60 ms u sva tri dela (80/80/75 uparenih paketa). Početni PTS segmenta nije pouzdan za ovu razliku jer prvi prisutni audio paket nije isti u oba segmenta.

| Položaj u sesiji | Razlika PDT proxy − original | Razlika PTS istih audio paketa | Nađeni parovi |
| --- | --- | --- | --- |
| Početak | +205 ms | +60 ms | 80 |
| Sredina, oko 30 min | +205 ms | +60 ms | 80 |
| Kraj, oko 60 min | +205 ms | +60 ms | 75 |

Odstupanje između ta dva sata je 145 ms i mora se objasniti u zajedničkom ugovoru. U ovom paru nije bilo oznaka diskontinuiteta. Poravnanje audio paketa nije dokaz sinhronizacije slike i zvuka pri reprodukciji; to će biti poseban test. Podaci o sesiji i sadržaju ostaju anonimizovani.

### Sintetički proxy → original test

Izvor: 6 s HLS, original 320×180 H.264 + 2 AAC trake, proxy 160×90 H.264 + 1 AAC traka. Proxy i original imaju različit GOP (3 s / 2 s), isti UTC anchor i `PROGRAM-DATE-TIME`; oba aktivna manifesta nemaju `ENDLIST` i sadrže oznaku `DISCONTINUITY`. Oznaka reza na proxy vremenu: IN 1,24 s, OUT 3,24 s. Originalni exporter kopira samo završene segmente potrebnog opsega u privremeni VOD manifest i čuva obe audio trake. Poređenje je urađeno po hash vrednosti dekodiranih kadrova originala i lossless kodiranog finalnog klipa.

| FPS originala | Prvi kadar: cilj → izvoz | Poslednji kadar: cilj → izvoz | Odstupanje IN / OUT |
| --- | --- | --- | --- |
| 25 | 31 → 31 | 80 → 80 | 0 / 0 kadrova |
| 30 | 38 → 37 | 97 → 97 | −1 / 0 kadar |
| 50 | 62 → 61 | 161 → 161 | −1 / 0 kadar |
| 60000/1001 (59,94) | 75 → 74 | 194 → 193 | −1 / −1 kadar |

Uzrok odstupanja je vremenski `-ss`/`-t` nad HLS PTS-om: dekoder može uključiti kadar neposredno pre zadate oznake. U dodatnom razvojnom testu `trim=start_frame:end_frame` nad dekodiranim originalnim kadrovima i `atrim` nad obe audio trake daje **0/0** na sva četiri sintetička CFR para. Ovaj filter još nije uključen u servis: zahteva pouzdan broj kadrova/FPS i audio sample rate kroz prekide, a rekodira audio umesto da kopira pakete.

Ovo meri prototip lokalnog eksporta, ne garantovanu preciznost Media Engine-a. U ovom kratkom testu diskontinuitet je samo oznaka u manifestu; zaseban duži test ispod sadrži stvarni PTS reset. `archive()` poravnava samo kraj preko prvog audio streama, dok `archiveInterval()` direktno seče originalni UTC opseg i koristi stream copy; ove dve putanje nisu ekvivalentne. Fiksni korak 1/50 s u editoru sada se menja samo kada razvojni izvor dostavi FPS; browser seek i dalje ne garantuje kadar bez verifikovanog vremenskog mapiranja.

Razvojni exporter lossless kodira samo finalni klip iz originalnih kadrova, kopira sve originalne audio trake i ograničava zahtev na 120 s, 128 segmenata i 2 GiB ulaznih segmenata. Nije povezan sa produkcionim editorom ni sa daljinskim Media Engine skladištem. Za daljinski adapter još treba potvrđen način autentikacije, opseg ovlašćenih hostova, trajanje URL-a i status zatvorenih segmenata.

Za zajednički ugovor tražiti racionalni FPS, stabilan UTC anchor za oba DVR izvora, eksplicitno mapiranje UTC/PTS preko diskontinuiteta, identitete svih audio traka, potvrdu da je segment zatvoren i dostupan, te odvojene autorizovane URL-ove za browser proxy i backend original. Q1–Q8 ostaju otvorena.

### Duži signal i browser provera

Razvojni generator pravi 140 s HLS sa vidljivim brojem kadra/timecode-om, originalom 640×360/50 FPS i dve AAC trake, proxy-jem 320×180/50 FPS i jednom AAC trakom. Dva nezavisna 70 s izvora simuliraju reconnect: poslednji video PTS pre prekida ide do 71,42 s, a prvi posle prekida ponovo počinje od 1,44 s (i original i proxy). Oba manifesta imaju kontinualni UTC/PDT i stvarni PTS reset. Test izvoza 65–75 s prolazi preko granice, čuva obe originalne audio trake i daje oko 500 kadrova/10 s. SQLite test potvrđuje utakmicu A → oslobađanje kanala → utakmicu B uz dostupnu staru sesiju.

U eksportu obe originalne audio trake počinju najviše 50 ms od video početka i završavaju najviše 100 ms od njegovog kraja. Ovo je provera vremenskih oznaka i trajanja, ne perceptivni A/V test stvarne utakmice. Lokalni HTTP fixture služi rastuće proxy/original HLS manifestne i TS segmente; dva testa potvrđuju rast, dostupnost segmenta i odbijanje pokušaja izlaska iz fixture direktorijuma. Njegove `/fixture` putanje su isključivo testni protokol, ne predlog konačnih Media Engine ruta.

Browser test je koristio localhost HTTP fixture sa aktivnim manifestom bez `ENDLIST`. U Chrome-u je izvorno HLS grananje prikazivalo video, ali `seekable` i PDT nisu bili dostupni, pa UTC seek nije radio. Razvojni proxy modul zato eksplicitno koristi HLS.js; produkcioni player ostaje nepromenjen. Posle izmene potvrđeni su rast seekable opsega, seek sa oko 90 s na raniji deo oko 10 s dok snimanje traje, playback kroz reset na 70 s i povratak na Proxy Live. Browser nije dobio originalni URL.

### Eksport benchmark (lokalni sintetički signal)

Jedno merenje po dužini, Windows/PHP 8.3/FFmpeg 9.0.2, original 640×360/50 FPS + dve AAC trake, trenutni lossless x264 `qp=0` profil. CPU je zbir PHP i FFmpeg procesa; 100% znači jedno puno jezgro. Privremeni disk je maksimum u direktorijumu za snapshot segmenata i ne uključuje konačni fajl.

| Klip | Zidno vreme | CPU vreme / prosečna jezgra | Vrhunac CPU | RAM vrhunac | Izlaz | Privremeni disk |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 10 s | 1,40 s | 2,48 core-s / 1,77 | 643% | 107,7 MiB | 11,70 MiB | 2,16 MiB |
| 30 s | 1,87 s | 5,59 core-s / 2,99 | 655% | 111,4 MiB | 35,41 MiB | 5,77 MiB |
| 60 s | 3,00 s | 11,08 core-s / 3,69 | 692% | 110,7 MiB | 70,90 MiB | 11,17 MiB |
| 120 s | 5,32 s | 22,69 core-s / 4,26 | 617% | 111,3 MiB | 141,71 MiB | 21,98 MiB |

Ovo nije kapacitetni test za 1080p original, konkurentne operatore ili produkcionu mašinu. Lossless izlaz od oko 1,18 MiB/s nije automatski produkcioni profil; pre odluke uporediti kvalitet, toleranciju reza, CPU i skladištenje za stream copy, ciljano rekodiranje kratkog GOP-a i dogovoreni finalni profil.

### Regresija i izolovani CI

Fokusirani Media Engine testovi, postojeći `ClipArchiveCopyTest` i Node testovi prolaze. Širi skup postojećih testova (`ClipArchiveCopy`, `StreamcutHlsArchive`, `StreamcutContext`, `OperatorStreams`) završio je sa 22 testa i jednim padom: `StreamcutHlsArchiveTest::test_approval_can_export_mp4_from_saved_hls_segments` očekuje `data-hls-url` kontekstnu rutu, dok postojeći `_detail.blade.php` bira live-preview URL. Ni view ni ovaj test nisu menjani u ovoj celini; pad je evidentiran za posebno razrešenje. To nije dokaz da produkcioni izvoz ne radi.

**Odvojena regresiona provera, 17.12.2026:** `Clipper-2C.zip` nije pronađen lokalno; video validacija paketa nije pokretana. Čist, detached `origin/main` na `64a6c27` testiran je u zasebnom worktree-u, bez promene praćenih fajlova. Isti `StreamcutHlsArchiveTest` pada ranije: `User::factory()->create()` ne popunjava obavezni `users.company_id` (5 tvrdnji pre greške). Na razvojnoj PR grani fabrika popunjava to polje, pa test stiže do `data-hls-url` aserta i pada tamo. `StreamcutHlsArchiveTest.php` i `_detail.blade.php` su identični između `origin/main` i PR grane; nesklad u očekivanom i prikazanom URL-u postoji u oba izvora. **Isti konkretni URL pad nije izvršno potvrđen na neizmenjenom `origin/main`**, jer ga ranija fabrička greška blokira. Privremeni pokušaj da se testna fabrika lokalno prilagodi naišao je na nepostojeću `companies` tabelu na osnovnoj grani; pokušaj je uklonjen, baseline worktree je čist. Obe regresije rešavati odvojeno od Media Engine integracije.

### Clipper-2C legacy paket — regresiona validacija

Paket je naknadno dostavljen u `C:\Users\necas\OneDrive\Desktop\test`. `tests/validate_clipper_2c.py` čita ZIP, kontrolne sume, JSON mape i već raspakovani identični medij bez izmene izvora. Sve četiri spoljne SHA-256 sume iz `SHA256SUMS.txt` i ZIP CRC prolaze; svaki raspakovani fajl ima iste bajtove kao u ZIP-u. SHA-256 i veličine svih 14 TS/mapa poklapaju se sa `DVR-2C-fixtures.json`.

| Epoha | FPS / korak | Mapirano proxy kadrova | Potvrđeno u originalu |
| --- | --- | ---: | ---: |
| 0 | 25/1 · 1 | 150 | 150 |
| 1 | 30/1 · 1 | 180 | 180 |
| 2 | 50/1 · 1 | 300 | 300 |
| 3 | 60000/1001 · 1 | 360 | 360 |
| 4 | 25/1 · 2 | 75 | 75 od 150 originalnih |

**Ishod: 1.065/1.065.** Nezavisno dekodirani desetobitni vidljivi broj kadra i video PTS u svakom proxy TS-u tačno odgovaraju JSON trojkama; originalni TS sadrži isti broj kadra na navedenom originalnom PTS-u. Prošlo je svih pet dostavljenih lookup upita, uključujući PTS 270180 na početku druge sekvence epohe 3. Provereni su redosled kadrova, konstantan mux offset, UTC/PDT prvog kadra, susedne granice segmenata i pozitivne praznine između epoha (2, 2, 2 i 1,993989 s). Kod half profila 75 neobjavljenih originalnih kadrova ostaje nemapirano, bez interpolacije. PTS nizovi obe audio trake u originalu i proxy-ju identični su za ukupno 2.830 paketa. Probni klip `[30,120)` kodiran iz originalnog TS-a sadrži tačno kadrove 30–119 i obe audio trake. Ovo je izolovan razvojni FFmpeg eksport, ne potvrda postojećeg Clipper eksportnog profila.

Paket je iz prethodne verzije ugovora. Ne pokriva 33-bitni PTS wrap, restart samo Proxy enkodera, trajnu dostupnost originalnih kadrova niti novi Contract 2.0. Nije korišćen za daljinski REST adapter; taj adapter čeka potvrđen zajednički ugovor i završetak DVR/Proxy integracije.

Izolovani `.github/workflows/media-engine-integration.yml` radi na relevantnim putanjama draft PR-a i ručno, generiše jednokratni 140 s signal, pokreće PHP/Node/HTTP fixture testove i gradi assete. Ne koristi produkcionu bazu ni signal. [Prvo GitHub izvršavanje za `e02494f`](https://github.com/Hitman2002/cliperquick/actions/runs/50110960767) prošlo je za 1 min 34 s. Naredne izmene trackera ponovo pokreću isti workflow.

![Aktivni Proxy DVR](media-engine-growing-dvr.jpg)

![Seek na raniji deo tokom snimanja](media-engine-growing-seek.jpg)

![Reprodukcija posle reconnect-a](media-engine-reconnect-playback.jpg)

![Povratak na Proxy Live](media-engine-proxy-live.jpg)

## Odluke koje važe za razvoj

| ID | Odluka | Izvor / razlog |
| --- | --- | --- |
| D1 | Operator gleda Proxy Live i Proxy DVR; originalni stream/URL se ne šalje operatorskom browseru. | Zahtev za dopunu 17.12.2026. |
| D2 | Finalno sečenje i eksport čitaju Original DVR konkretne sesije. | Zahtev za dopunu 17.12.2026. |
| D3 | Kanal i DVR sesija imaju odvojene identifikatore; stara sesija ostaje dostupna posle ponovne upotrebe kanala. | Phase 2 zahtev. |
| D4 | Dok API ugovor nije potvrđen, koristiti mock i sintetičke medije; bez konačnih REST ruta i produkcionog preusmeravanja. | Phase 2 ograničenja. |
| D5 | Clipper ne dobija novi streaming/DVR motor; precizno kodiranje je dozvoljeno samo kao deo eksporta klipa kada stream copy ne ispunjava dogovorenu toleranciju. | Podela odgovornosti. |

## Otvorena pitanja i zavisnosti

| ID | Pitanje / zavisnost | Ko potvrđuje | Status |
| --- | --- | --- | --- |
| Q1 | Kako API vraća URL i prava pristupa za sva četiri logička izvora? Da li originalni Live uopšte treba Clipper-u? | Media Engine + Clipper | Otvoreno |
| Q2 | Da li Proxy DVR i Original DVR dele stabilan UTC anchor po sesiji, `PROGRAM-DATE-TIME`, `MEDIA-SEQUENCE` i eksplicitne diskontinuitete? | Media Engine | Otvoreno |
| Q3 | Kada je segment završen i garantovano čitljiv, i koliko dugo URL/segment ostaje dostupan dok snimanje traje i posle stop-a? | Media Engine | Otvoreno |
| Q4 | Koji video/audio kodeci, FPS, GOP i broj audio traka su garantovani za original i proxy? | Media Engine + operativni tim | Otvoreno |
| Q5 | Koja je prihvatljiva tolerancija reza, izražena u broju kadrova za početak i kraj? | Product/operateri | Otvoreno |
| Q6 | Kako Laravel backend, browser i FFmpeg odvojeno dobijaju pristup bez izlaganja administratorskog tokena? | Oba tima | Otvoreno |
| Q7 | Šta API vraća posle prekida/reconnect-a: nova sesija ili diskontinuitet unutar iste sesije, i kako prijavljuje nepotpun opseg? | Media Engine | Otvoreno |
| Q8 | Koje su trajanje čuvanja, Storage Box pravila, dozvoljena latencija i broj operatora po kanalu? | Product/operativni tim | Otvoreno |

## Dnevnik napretka

| Datum | Promena / dokaz | Sledeće |
| --- | --- | --- |
| 16.12.2026. | Objavljen početni tehnički inventar na razvojnoj grani, commit `2e9aee8`. | Dopuniti proxy/original tok. |
| 17.12.2026. | Potvrđeni parametri iz Clipper koda; pripremljen paket pitanja i ovaj tracker. Bez produkcionih izmena i bez novih merenja video signala. | Izmeriti reprezentativne lokalne proxy/original uzorke i dobiti odgovore Q1–Q8. |
| 17.12.2026. · F2 | Dodat izolovani `MediaEngineClientInterface`, `MockMediaEngineClient`, DTO operacije i DI koji je podrazumevano isključen. Mock nema stvarne REST rute; test: 2 testa, 11 tvrdnji. Lokalni `vendor` je samo razvojni junction; produkcioni tok nije vezan za klijent. | Proširiti negativne testove, zatim model veze događaj–kanal–sesija. |
| 17.12.2026. · F3 | Dodate razvojne tabele za assignment i istoriju DVR sesija. Jedinstveni aktivni ključ kanala i događaja sprečava preklapanje; oslobađanje čuva staru sesiju. SQLite: 3 testa, 6 tvrdnji. | Mock i player scenario aktivnog DVR-a. |
| 17.12.2026. · F4 | Dodat izolovani proxy player modul sa izborom Live/DVR, UTC seek u dostupnom opsegu i povratkom na Live; Node: 2 testa. Editor sada može da koristi prosleđeni FPS umesto fiksnih 1/50 s; bez metadata zadržava dosadašnji korak. Nema operatorske rute koja aktivira novi modul. | Sintetički video parovi, stvarna preciznost i export iz originala. |
| 17.12.2026. · F5 | Lokalni exporter validira segmente, odbija nebezbedan/nedovršen opseg i pravi privremeni VOD snapshot samo potrebnih završenih TS segmenata. Aktivni manifest bez `ENDLIST` direktno zadržava FFmpeg u čekanju, što testni snapshot rešava. Remote adapter ostaje otvoren do Q1/Q3/Q6. | Ugovor za siguran pristup originalnim segmentima. |
| 17.12.2026. · F6 | Sintetički parovi na 25/30/50/59,94 FPS, različiti GOP, dve originalne audio trake, UTC/PDT i oznaka diskontinuiteta. Prvi/poslednji kadar izmeren u tabeli; fokusirani PHPUnit: 11 testova, 88 tvrdnji; Node: 2 testa. Dodate razvojne fabrike i samostalni seeder. Stvarni PTS reset i A/V drift nisu provereni. | Stvarni upareni signal, auth/URL ugovor i integracija adaptera. |
| 17.12.2026. · F7 | Razvojni commit `df4ef9d` je pushovan; otvoren [draft PR #1](https://github.com/Hitman2002/cliperquick/pull/1). Bez merge-a, deployment-a i preusmeravanja operatora. | Nastaviti po Q1/Q3/Q6 i uraditi stvarni A→B scenario. |
| 17.12.2026. · validacija stvarnog para | Read-only pregled jedne arhivirane sesije: 1.800 segmenata, proxy 720p50 i original 1080p50, po jedan AAC; PDT razlika +205 ms, hash-upareni audio PTS +60 ms na početku/sredini/kraju. Nema kopiranja medija ni produkcionih izmena. | Duži sintetički signal sa stvarnim PTS resetom, dve audio trake i browser proverom. |
| 17.12.2026. · reconnect i browser | Generisan 140 s signal sa vidljivim timecode-om i stvarnim PTS resetom. Reconnect export i A→B scenario: 3 PHP testa, 20 tvrdnji. Localhost HTTP fixture + Chrome/HLS.js: rast manifesta, raniji DVR seek, playback preko prekida, Proxy Live. Četiri screenshot-a u docs. | Benchmark, istraživanje jedne frejm razlike, regresija i izolovani CI. |
| 17.12.2026. · preciznost i benchmark | Testni frame-indexed filter dao je 0/0 kadrova na 25/30/50/59,94 FPS; postojeći vremenski exporter ostaje nepromenjen. Izmereni 10/30/60/120 s lossless exporti i resursi su u tabeli. | Proveriti indeksni pristup na stvarnom VFR/reconnect signalu i usaglasiti finalni profil. |
| 17.12.2026. · regresija i CI | Lokalni HTTP fixture testovi prolaze; evidentiran jedan pad u postojećem StreamcutHlsArchive testu. Izolovani GitHub CI za `e02494f` prošao je za 1 min 34 s. | Razrešiti postojeći view/test nesklad odvojeno; novi SHA ponovo proveriti kroz CI. |
| 17.12.2026. · Clipper-2C i baseline | Paket prvobitno nije bio lokalno dostupan. Čist `origin/main` (`64a6c27`) ima crven StreamcutHlsArchive test, ali ranije na obaveznom `users.company_id`; identični test/view izvori nose i URL nesklad, koji na main nije dostignut. | Regresione greške rešavati nezavisno; remote DVR adapter čeka zajednički API ugovor. |
| 17.12.2026. · legacy 2C validacija | Po naknadnoj dostavi proverene su sve spoljne i unutrašnje sume, 14 mapa i 1.065/1.065 proxy/original kadrova; pet lookup primera, obe audio trake i probni originalni klip 30–119 prolaze. | Contract 2.0 validirati zasebno nakon isporuke; bez REST adaptera do potvrđenog ugovora. |

## Šablon za naredni upis

`Datum · faza/ID · urađeno · dokaz (fajl, test, commit) · šta nije potvrđeno · sledeći korak · odgovorna osoba`
