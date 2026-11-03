# Streamcut callback prijem

Za svaki događaj administrator podešava HLS izvor i, po mogućstvu, `sportEventId` na `/admin`. Na istoj kartici vidi callback URL oblika `https://vas-domen/api/events/{eventId}/streamcut`. Taj URL i vrednost `STREAMCUT_CALLBACK_SECRET` iz serverovog `.env` treba bezbedno dostaviti kolegi koji pokreće Streamcut. Tajna se ne prikazuje u admin panelu.

Adresa mora biti dostupna Streamcut serveru preko HTTPS-a. Lokalni `127.0.0.1` URL prikazan u razvojnom okruženju radi samo na tom računaru; za spoljašnji server treba javni domen ili odgovarajući tunel.

Streamcut posao treba da uključi `time.utc`. Callback ne sadrži video ni URL klipa. `inUtc` i `outUtc` povezuju finalni rez sa HLS DVR segmentima. Bez njih se poruka čuva kao `needs_media`, ali se ne pravi neupotrebljiv klip u Combo listi. HLS DVR moraa još da sadrži ceo interval u trenutku prijema. Trenutni izvoz podržava lokalni HLS pod `/live-preview/.../index.m3u8`; za udaljeni HLS izvor potreban je poseban izvoz videa ili video URL od Streamcut servisa.

Za fini rez se odmah čuva originalni finalni klip. Dodatni radni snimak obuhvata podrazumevano 20 sekundi pre `inUtc` i 20 sekundi posle `outUtc`. Administrator menja obe vrednosti za svaki event na `/admin` (0–120 s); globalne podrazumevane vrednosti su `STREAMCUT_CONTEXT_BEFORE_SECONDS` i `STREAMCUT_CONTEXT_AFTEmdaksjasdnR_SECONDS` u `.env`. Podešavanje po eventu ima prednost. Kada se promene, radni snimak se pri sledećem otvaranju ponovo pravi dok su izvorni segmenti u DVR-u.

Pošto deo **posle** klipa može stići u HLS tek nakon finalnog callback-a, `ArchiveStreamcutContext` se odlaže do kraja tog intervala i obrađuje u redu `streamcut-context`. U lokalnom radu `watch-hls.ps1` pokreće i zaustavlja worker zajedno sa prenosom. Na serveru treba stalno pokrenuti `php artisan queue:work streamcut_context --queue=streamcut-context --sleep=1 --timeout=300 --tries=6`. Otvaranje modala takođe pokušava da napravi kontekst ako posao još nije završen. Ako je DVR već istekao, originalni finalni klip ostaje dostupan, ali se nedostajući okolni kadrovi ne mogu rekonstruisati.

Operator u modalu gleda radni snimak i pomera početak/kraj. Dugme **Odobri klip** izvozi novi finalni MP4 samo iz označenog intervala; originalni radni snimak ostaje za kasniju korekciju.

Prijem proverava `X-Streamcut-Event`, UUID u `X-Streamcut-Delivery`, Unix vreme u `X-Streamcut-Timestamp` (odstupanje do pet minuta) i `X-Streamcut-Signature`. Potpis je `sha256=` + HMAC-SHA256 nad `timestamp + "." + raw JSON body`, sa `STREAMCUT_CALLBACK_SECRET` kao ključem. Potpis se pravi nad tačnim bajtovima poslatog tela.

Prijem čuva svaku isporuku i odgovorom `202` potvrđuje duplikate. Starija `seq` vrednost ne menja noviji zapis za isti highlight ID. `highlights.provisional` se evidentira bez klipa. `highlights.final` i `job.done` stvaraju klip sa statusom **Na čekanju** tek kada je video trajno sačuvan. Replay čeka glavni highlight iste `groupId` grupe da preuzme podatke o događaju. `highlights.replaced` uklanja prethodni rez iz operatorovog toka; naknadni novi final može da ga zameni. `job.done` čuva postojeće operatorovo odobrenje kada je završni snapshot identičan. `job.failed` se evidentira u tabeli poslova.

Tabele `streamcut_jobs`, `streamcut_deliveries` i `streamcut_highlights` služe kao evidencija prijema. U admin panelu brojači **Spremno** i **Čeka video** olakšavaju proveru. Greške izdvajanja videa nalaze se u `streamcut_highlights.archive_error`. HTTP `401` znači loš potpis, `409` pogrešan event ili posao povezan sa drugim eventom, a `422` neispravnu poruku. Kolegin servis po svojoj dokumentaciji ne ponavlja većinu `4xx` odgovora; `5xx`, `408`, `429` i mrežne greške ponavlja.
