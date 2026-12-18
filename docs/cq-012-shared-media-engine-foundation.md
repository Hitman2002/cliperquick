# CQ-012 — Zajednička Media Engine osnova

## Granica sistema

```mermaid
flowchart LR
  A[Admin upravljanje] --> P[MediaChannelAccess]
  B[Read-only monitoring] --> P
  B --> S[ChannelMonitoringService]
  S --> M[MediaEngineAssignment i RecordingSession]
  S --> I[ChannelMonitoringSource]
  A --> R[ChannelReservationService]
  R --> M
  I --> W[PersistentMockMediaEngineClient]
  C[MediaEngineClientInterface] --> W
  W --> T[MockMediaEngineStateStore]
  T --> D[(Izolovana mock state tabela)]
  W --> K[MockMediaEngineClient]
  K -. tek po Contract 2.0 validaciji .-> E[Realni adapter]
```

`MediaEngineClientInterface` ostaje postojeći izlazni ugovor Clipper-a. `ChannelMonitoringSource` je zaseban **interni** read-only ugovor za snapshot. Ne definiše REST rute ni spoljašnju Media Engine šemu. Oba interfejsa u `mock` režimu dobijaju isti stateless wrapper; in-memory singleton više nije izvor trajnosti. Podrazumevani `MEDIA_ENGINE_DRIVER` je i dalje `disabled`; store dodatno odbija rad van `local` i `testing` okruženja. Nijedan produkcioni adapter nije registrovan. Nove korisničke stranice i playback endpoint-i nisu deo CQ-012.

## Kanali, dodele i identiteti

Mock ima deset stabilnih kanala `channel-a` do `channel-j`, sa imenima `Mock Channel 1` do `Mock Channel 10`. Redosled i identitet se ne menjaju kada se menja signal ili utakmica. `ChannelMonitoringService` spaja snapshot sa aktivnom `MediaEngineAssignment` rezervacijom. Nikada ne uzima poslednju istorijsku sesiju kao dokaz aktivnog medija. Postojeći jedinstveni aktivni `channel_id` i `event_id` ključevi u bazi sprečavaju dve konkurentne rezervacije; oslobađanje čuva istorijsku sesiju. Nova recording sesija na istoj dodeli ne može se prikačiti dok prethodna nije završena.

Interni snapshot predviđa: identitet/naziv kanala, signal (`online`, `offline`, `waiting`, `reconnecting`, `error`), rezervaciju/dodelu, događaj, stanje i ID recording sesije, original timeline ID, proxy generation ID, dostupnost Proxy Live/DVR, bitrate, FPS, rezoluciju, broj audio kanala/nivoe, RTT, packet loss, upozorenja i vreme poslednje promene. Nepoznata telemetrija i vreme pre prve mock promene su `null`; prazna lista upozorenja znači da mock ne emituje upozorenje. Mock ne proizvodi izmišljene vrednosti za mrežnu ili medijsku telemetriju. Mock vreme raste deterministički od fiksnog sintetičkog početka; nije izmereno vreme izvora.

Recording session ID menja se pri novom snimanju. Original timeline ID pripada toj sesiji. Restart proxy generation menja samo proxy ID, bez promene original timeline ili recording session ID-a. ID-jevi nisu vremenska mapa; mapiranje proxy PTS/UTC/original zahteva potvrđene Contract 2.0 podatke. Nema proizvoljnog vremenskog offset-a. Browser u budućem toku dobija Proxy Live/DVR; original DVR koristi samo backend pri završnom eksportu.

**Pravilo usaglašavanja:** aktivna rezervacija mora imati jednak `channel_id` i `active_channel_key`, kao i jednak `event_id` i `active_event_id`. Snapshot-ov `recording_event_id` mora biti događaj te rezervacije. Njegov `recording_session_id` mora se tačno poklopiti sa sesijom koja pripada istoj aktivnoj dodeli, čiji je status `accepted` ili `recording` i koja nema `stopped_at`. Tek tada se prikazuju sesijski identiteti i Proxy dostupnost. Nepoznat, star ili neusaglašen snapshot daje `recording_state=unavailable`, `null` za sesijske i telemetrijske vrednosti i `false` za oba Proxy indikatora; odgovor sadrži samo neutralno upozorenje `recording_identity_unverified`. Prethodna sesija ostaje u istoriji svoje stare dodele. Nedostupan mock baca grešku, pa budući HTTP sloj treba da vrati 503 bez medijskih podataka. Novi adapter ne sme koristiti fallback na istorijski zapis.

## Dozvole

| Uloga / stanje | Pregled kanala | Upravljanje kanalom | Kreiranje utakmice | Editor/klipovi |
| --- | --- | --- | --- | --- |
| Administrator sa važećim nalogom | svih 10 mock kanala | dozvoljeno kroz odvojenu admin autorizaciju | dozvoljeno | prema postojećim pravilima |
| Live Manager | samo kanal aktivno rezervisan za eksplicitno monitoring dodeljen događaj | zabranjeno | zabranjeno | zabranjeno, i uz zaostalu operatorsku dodelu |
| Operator / stream operator | samo kanal aktivno rezervisan za eksplicitno dodeljen događaj | zabranjeno | zabranjeno | postojeća prava nad dodeljenim događajem |
| Gost, nedodeljen, istekao, pozivnica na čekanju, obrisan | ništa | zabranjeno | zabranjeno | zabranjeno |

Pripadnost kompaniji ne daje pristup. `MediaChannelAccess` proverava period naloga i eksplicitnu dodelu; monitoring servis filtrira pre vraćanja snapshot-a. Fizička rezervacija je uslov vidljivosti, ali sama nije korisničko pravo. Obrnuto, monitoring dodela bez aktivne rezervacije ne otkriva kanal. Novi HTTP kontroleri moraju zasebno proveravati autorizaciju na backendu za svaku read/write radnju; skrivanje UI kontrole nije zaštita. Admin operacije u postojećem `MediaEngineClientInterface` nisu automatski izložene ovom osnovom.

## Deterministički mock scenariji

Početni kanali uključuju svih pet stanja signala, bez aktivne sesije i proxy playback-a. `setSignalState` simulira prekid, reconnect i oporavak; `setProxyAvailability` simulira prisutan/odsutan Proxy Live i DVR. Postojeće asinhrone mock operacije pokreću/zaustavljaju kanal i recording session; novo snimanje može biti vezano za drugu utakmicu tek nakon zaustavljanja prvog. `restartProxyGeneration` zahteva sesiju i menja samo proxy identitet. Zakasneli stop stare sesije menja njenu istoriju operacije, ali ne briše noviju aktivnu sesiju. Neuspešni start uklanja sesijske identitete i dozvoljava novi pokušaj. `setAvailable(false)` zadržava eksplicitno ponašanje nedostupnog servisa.

`PersistentMockMediaEngineClient` učitava i upisuje stanje za svaku operaciju kroz `MockMediaEngineStateStore` u jednoj DB transakciji i zaključanom redu. Tako status, idempotency ključevi i scenariji opstaju između nezavisnih PHP instanci/zahteva; test to proverava kroz ponovno podizanje Laravel aplikacije nad izolovanom SQLite datotekom. `resetScenario()` briše samo jedan razvojni mock red i ponovo daje početnih deset kanala; nije korisnički endpoint. Tabela je odvojena od stvarnih rezervacija i snimaka. Sve vrednosti i URL-ovi su sintetički; `media-engine.invalid` nije stvarni servis.

## Podela narednog rada

| Tok | Odgovornost i vlasništvo nad fajlovima |
| --- | --- |
| Agent A — CQ-004 do CQ-008 | Live Monitoring Center: multiview, lifecycle playera, read-only telemetrija/VU, proxy playback, DVR navigacija, upozorenja. Njegovi novi kontroleri, Blade i JS fajlovi treba da koriste `ChannelMonitoringService`, bez direktnog čitanja admin tokena. |
| Agent B — CQ-013 i CQ-014 | Media Channel Management: admin stranica, rezervacije, dodele, konfiguracija mock kanala, mock upravljačke operacije, pregled recording sesija. Njegovi novi kontroleri/Blade fajlovi treba da koriste `ChannelReservationService` i eksplicitnu admin autorizaciju. |

Zajedničke fajlove `MediaEngineClientInterface.php`, `MockMediaEngineClient.php`, `PersistentMockMediaEngineClient.php`, `MockMediaEngineStateStore.php`, `ChannelMonitoringSource.php`, `ChannelMonitoringService.php`, `MediaChannelAccess.php`, `ChannelReservationService.php`, `MediaEngineAssignment.php`, `MediaEngineRecordingSession.php`, `AppServiceProvider.php`, `config/media_engine.php`, njihove migracije i testove agenti ne menjaju nezavisno bez koordinacije. `routes/web.php`, `User.php`, postojeći operator/admin Blade i HLS player su dodatne tačke mogućeg preklapanja. Ova podela je plan za budući rad, ne pokretanje dva agenta u CQ-012.

## Zavisnosti od Contract 2.0 i rizici

- Potvrditi stvarni REST/OpenAPI ugovor, autentičnost i trajanje kratkotrajnih potpisanih playback URL-ova, autorizaciju playera, CORS i CDN ponašanje pre realnog adaptera. Servisni i administratorski Bearer tokeni nikad ne idu u browser.
- Potvrditi identitete kanala, dodele, sesije, operacije i proxy generation; `PROGRAM-DATE-TIME`, `DISCONTINUITY`, PTS wrap/restart i mapiranje UTC/PTS/original. Ne zaključivati vremensku mapu iz mock ID-ja.
- Potvrditi dostupnost rastućeg Proxy DVR-a i trajno dovršenih original segmenata tokom snimanja, reconnect, retenciju i idempotentne asinhrone operacije.
- Postojeći javni `public/live-preview` i legacy `sourceUrl` nisu osnova za zaštićen playback. Bez provere distribucije ne može se tvrditi da je produkcioni video zaštićen.
- Mock snapshot i baza mogu privremeno odstupati; trenutni servis tada skriva medijske podatke. Budući adapter mora jasno razlikovati nepoznato stanje od potvrđenog stanja i rešavati zastarele revizije, nedostupnost i konflikte.

Reference: `docs/media-engine-integration-prep.md`, `docs/media-engine-integration-tracker.md`, `docs/media-engine-proxy-original-handoff.md`. Ta dokumenta opisuju pripremu i otvorene ugovorne tačke, a ne potvrđen finalni REST API.
