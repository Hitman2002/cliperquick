# Media Engine integracija — evidencija rada

Poslednje ažuriranje: 17.12.2026. Radna grana: `media-engine-integration-prep`. Ovaj dokument je mesto za status, odluke, dokaze i sledeći korak. Ažurirati red pri svakoj završenoj celini; rezultat označiti kao **potvrđeno u kodu**, **izmereno u testu** ili **dogovoreno sa Media Engine timom**. Polazni inventar je u [media-engine-integration-prep.md](media-engine-integration-prep.md); paket za kolegu je u [media-engine-proxy-original-handoff.md](media-engine-proxy-original-handoff.md).

## Trenutni status

| Faza | Status | Sledeći konkretan korak | Kriterijum završetka |
| --- | --- | --- | --- |
| 0. Inventar Clipper-a | Delimično završeno | Dopuniti stvarnim merenjima proxy/original signala, brojem audio traka i FPS | Parametri iz koda i izmereni mediji su razdvojeni; uzorci su anonimni |
| 1. Zajednički ugovor | Čeka Media Engine tim | Usaglasiti četiri logička izvora, identitet sesije, vremenske oznake i autentikaciju | Odobrena verzija ugovora sa primerima aktivnog i završenog DVR-a |
| 2. Izolovan PHP klijent | Nije početo | Interfejs, DTO, tipizirana stanja, mock provider i testovi bez stvarnog API-ja | Testovi prolaze; produkcioni tok nije preusmeren |
| 3. Veza događaj–kanal–sesija | Nije početo | Predlog šeme, atomska rezervacija i provera preklapanja | Razvojna migracija i testovi dvostruke rezervacije i ponovne upotrebe kanala |
| 4. Proxy player | Nije početo | Razvojni izbor Proxy Live / Proxy DVR uz isti operatorski interfejs | Seek i povratak na Live rade dok sesija raste; originalni URL nije u browseru |
| 5. Original DVR adapter | Nije početo | Bezbedno čitanje samo potrebnih završenih segmenata | Ograničeni disk/RAM/vreme, validacija izvora, nedostajući segment se odbija |
| 6. Eksport i preciznost | Nije početo | Sintetički proxy/original parovi pri više FPS i audio profila | Izmeren prvi/poslednji kadar, A/V sinhronizacija i kvalitet finalnog klipa |
| 7. Predaja | Nije početo | Kompletan scenario A→B, negativni testovi i draft PR | Rezultati, screenshotovi, commit SHA i otvorena pitanja u draft PR-u |

## Potvrđeno i još nepotvrđeno

- **Potvrđeno u Clipper kodu:** `PreviewSrtStream` sa `--low-bandwidth` pravi proxy visine 720 px, H.264 NVENC (`p4`, `yuv420p`, `3500k`, max `3500k`, buffer `7000k`, GOP `100`, scenecut `0`). Nema prisilno zadat FPS. Paralelna originalna HLS grana koristi video/audio stream copy. Obe koriste cilj segmenta 2 s i `PROGRAM-DATE-TIME`.
- **Potvrđeno u Clipper kodu:** `ClipArchiveService::alignPreviewTime()` traži podudarne audio pakete između proxy i originala. Traži najmanje tri podudaranja, raspon offseta manji od 40 ms, originalni segment do 6 s od proxy segmenta. Metoda se poziva u `archive()` za kraj intervala; `archiveInterval()` ne poziva je. `segmentTiming()` čita samo prvi audio stream za poravnanje.
- **Potvrđeno u Clipper kodu:** editor korak nazvan pomeranje za kadar iznosi fiksnih 1/50 s. To nije dokaz preciznosti jednog kadra na izvoru od 25, 30 ili 59,94 FPS.
- **Potvrđeno u pregledanoj Media Engine grani `feature/local-media-pipeline`:** [predlog API ugovora](https://github.com/Hitman2002/kliper-media-engine/blob/feature/local-media-pipeline/docs/api-contract.md) je označen kao neimplementiran; lokalni media pipeline daje HLS preview, ali ne DVR sesiju. Ovaj nalaz ne opisuje nužno druge ili novije grane Media Engine-a.
- **Nije izmereno:** stvarni proxy/original FPS, bitrate, rezolucije originala, kodeci i broj audio traka na reprezentativnim signalima; keyframe razlika; odstupanje prvog i poslednjeg kadra; ponašanje kroz reconnect; zahtevana tolerancija finalnog reza.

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

## Šablon za naredni upis

`Datum · faza/ID · urađeno · dokaz (fajl, test, commit) · šta nije potvrđeno · sledeći korak · odgovorna osoba`
