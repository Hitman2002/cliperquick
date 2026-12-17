# Media Engine integracija — evidencija rada

Poslednje ažuriranje: 17.12.2026. Radna grana: `media-engine-integration-prep`. Ovaj dokument je mesto za status, odluke, dokaze i sledeći korak. Ažurirati red pri svakoj završenoj celini; rezultat označiti kao **potvrđeno u kodu**, **izmereno u testu** ili **dogovoreno sa Media Engine timom**. Polazni inventar je u [media-engine-integration-prep.md](media-engine-integration-prep.md); paket za kolegu je u [media-engine-proxy-original-handoff.md](media-engine-proxy-original-handoff.md).

## Trenutni status

| Faza | Status | Sledeći konkretan korak | Kriterijum završetka |
| --- | --- | --- | --- |
| 0. Inventar Clipper-a | Delimično završeno | Pribaviti upareni stvarni proxy/original uzorak iste sesije | Izmeren jedan lokalni proxy segment i sintetički parovi; stvarni upareni uzorak nije dostupan lokalno |
| 1. Zajednički ugovor | Čeka Media Engine tim | Usaglasiti četiri logička izvora, identitet sesije, vremenske oznake i autentikaciju | Odobrena verzija ugovora sa primerima aktivnog i završenog DVR-a |
| 2. Izolovan PHP klijent | Mock i DI potvrđeni u kodu i testu | Pravi REST adapter tek posle potvrđenog ugovora | Idempotency replay, 202/accepted i nedostupnost testirani; produkcioni tok nije preusmeren |
| 3. Veza događaj–kanal–sesija | Potvrđeno u razvojnom kodu i SQLite testu | Dopuniti stanja sesije kada API ugovor bude poznat | Migracija i 3 testa potvrđuju zabranu dvostruke rezervacije i očuvanje stare sesije |
| 4. Proxy player | Razvojni modul i Node test potvrđeni | Priključiti kada backend dobije potvrđene proxy URL-ove i autorizaciju | Seek po UTC i povratak na Live testirani; originalni URL nije u modulu |
| 5. Original DVR adapter | Lokalni prototip potvrđen; daljinski adapter čeka URL/auth ugovor | Dodati siguran remote fetch uz ograničenja kada Q1/Q3/Q6 budu jasni | Lokalni snapshot samo potrebnih završenih segmenata; odbija nebezbedan i nedovršen opseg |
| 6. Eksport i preciznost | Sintetički testovi potvrđeni | Izmeriti stvarni upareni uzorak i A/V sync pre prihvatanja tolerancije | 25/30/50/59,94 FPS, dve originalne audio trake, različit GOP i diskontinuitet u manifestu |
| 7. Predaja | Draft PR otvoren, završna integracija nije potvrđena | Stvarni A→B scenario, remote adapter, negativni reconnect test i dokazi iz playera | Rezultati i Q1–Q8 u [draft PR #1](https://github.com/Hitman2002/cliperquick/pull/1); bez merge-a |

## Potvrđeno i još nepotvrđeno

- **Potvrđeno u Clipper kodu:** `PreviewSrtStream` sa `--low-bandwidth` pravi proxy visine 720 px, H.264 NVENC (`p4`, `yuv420p`, `3500k`, max `3500k`, buffer `7000k`, GOP `100`, scenecut `0`). Nema prisilno zadat FPS. Paralelna originalna HLS grana koristi video/audio stream copy. Obe koriste cilj segmenta 2 s i `PROGRAM-DATE-TIME`.
- **Potvrđeno u Clipper kodu:** `ClipArchiveService::alignPreviewTime()` traži podudarne audio pakete između proxy i originala. Traži najmanje tri podudaranja, raspon offseta manji od 40 ms, originalni segment do 6 s od proxy segmenta. Metoda se poziva u `archive()` za kraj intervala; `archiveInterval()` ne poziva je. `segmentTiming()` čita samo prvi audio stream za poravnanje.
- **Potvrđeno u Clipper kodu:** editor korak nazvan pomeranje za kadar iznosi fiksnih 1/50 s. To nije dokaz preciznosti jednog kadra na izvoru od 25, 30 ili 59,94 FPS.
- **Potvrđeno u pregledanoj Media Engine grani `feature/local-media-pipeline`:** [predlog API ugovora](https://github.com/Hitman2002/kliper-media-engine/blob/feature/local-media-pipeline/docs/api-contract.md) je označen kao neimplementiran; lokalni media pipeline daje HLS preview, ali ne DVR sesiju. Ovaj nalaz ne opisuje nužno druge ili novije grane Media Engine-a.
- **Izmereno na jednom lokalnom proxy segmentu:** 1280×720, H.264, 25 FPS, jedan AAC audio stream; ukupni bitrate TS segmenta oko 2,82 Mb/s, audio oko 134 kb/s. Ovo nije uparen proxy/original uzorak i ne dokazuje opšti profil kanala.
- **Nije izmereno na stvarnom uparenom signalu:** originalna rezolucija/bitrate, proxy/original PTS drift, A/V sinhronizacija, ponašanje kroz stvarni reconnect i zahtevana tolerancija finalnog reza.

### Sintetički proxy → original test

Izvor: 6 s HLS, original 320×180 H.264 + 2 AAC trake, proxy 160×90 H.264 + 1 AAC traka. Proxy i original imaju različit GOP (3 s / 2 s), isti UTC anchor i `PROGRAM-DATE-TIME`; oba aktivna manifesta nemaju `ENDLIST` i sadrže oznaku `DISCONTINUITY`. Oznaka reza na proxy vremenu: IN 1,24 s, OUT 3,24 s. Originalni exporter kopira samo završene segmente potrebnog opsega u privremeni VOD manifest i čuva obe audio trake. Poređenje je urađeno po hash vrednosti dekodiranih kadrova originala i lossless kodiranog finalnog klipa.

| FPS originala | Prvi kadar: cilj → izvoz | Poslednji kadar: cilj → izvoz | Odstupanje IN / OUT |
| --- | --- | --- | --- |
| 25 | 31 → 31 | 80 → 80 | 0 / 0 kadrova |
| 30 | 38 → 37 | 97 → 97 | −1 / 0 kadar |
| 50 | 62 → 61 | 161 → 161 | −1 / 0 kadar |
| 60000/1001 (59,94) | 75 → 74 | 194 → 193 | −1 / −1 kadar |

Ovo meri prototip lokalnog eksporta, ne garantovanu preciznost Media Engine-a. Sintetički diskontinuitet je oznaka u manifestu; stvarni PTS reset/reconnect nije simuliran. `archive()` poravnava samo kraj preko prvog audio streama, dok `archiveInterval()` direktno seče originalni UTC opseg i koristi stream copy; ove dve putanje nisu ekvivalentne. Fiksni korak 1/50 s u editoru sada se menja samo kada razvojni izvor dostavi FPS; browser seek i dalje ne garantuje kadar bez verifikovanog vremenskog mapiranja.

Razvojni exporter lossless kodira samo finalni klip iz originalnih kadrova, kopira sve originalne audio trake i ograničava zahtev na 120 s, 128 segmenata i 2 GiB ulaznih segmenata. Nije povezan sa produkcionim editorom ni sa daljinskim Media Engine skladištem. Za daljinski adapter još treba potvrđen način autentikacije, opseg ovlašćenih hostova, trajanje URL-a i status zatvorenih segmenata.

Za zajednički ugovor tražiti racionalni FPS, stabilan UTC anchor za oba DVR izvora, eksplicitno mapiranje UTC/PTS preko diskontinuiteta, identitete svih audio traka, potvrdu da je segment zatvoren i dostupan, te odvojene autorizovane URL-ove za browser proxy i backend original. Q1–Q8 ostaju otvorena.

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

## Šablon za naredni upis

`Datum · faza/ID · urađeno · dokaz (fajl, test, commit) · šta nije potvrđeno · sledeći korak · odgovorna osoba`
