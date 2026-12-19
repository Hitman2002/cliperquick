# CQ-003: redigovana klasifikacija početnog PHP suite-a

Polazna feature grana: `45a15a7e4e110be2909654bdc5e7a43b40739641`. Polazni develop: `240aff9465f7b5c73aed44a6dee275997aa7bdc6`.

Ponovljiva komanda (u svakom izolovanom worktree-u, posle `npm run build` i kreiranja praznog lokalnog `.env`):

```cmd
set APP_ENV=testing&& set APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=&& set DB_CONNECTION=sqlite&& set DB_DATABASE=:memory:&& php artisan test --compact --no-ansi --log-junit=storage\logs\cq003-result.xml
```

Rezultat feature: 86 neuspeha, 278 upozorenja, 3 označena prolaza, 10705 assertions. Rezultat develop: 86 neuspeha, 290 upozorenja, 5 označenih prolaza, 10807 assertions. Razlika u upozorenjima prati dodatne Media Engine testove. Svih 86 imaju isti naziv, tip izuzetka i prvu poruku greške na obe grane. Prvi prolaz bez Vite builda imao je 146 neuspeha na obe grane; dodatnih 60 su greške testnog okruženja. Prazan lokalni `.env` uklanja dotenv upozorenja bez produkcionih vrednosti.

Međustanje posle prvog CQ-003 kruga bilo je 81 neuspeh, 2 preskakanja i 303 prolaza (10888 assertions). Prvi sledeći prolaz, posle odobrenja poslovnih pravila, imao je 78 neuspeha i 2 greške. Posle ciljane popravke autorizacije, fixture-a i potvrđenih UI regresija lokalni suite je imao 384 prolaza, 0 neuspeha i 2 preskakanja (11333 assertions), pre generisanja dugačkog sintetičkog Media Engine signala. Tabela ispod čuva izvornu klasifikaciju 86 prijavljenih slučajeva; kasniji nalazi su opisani u odeljku „Završna stabilizacija”.

Ovaj dokument sadrži samo nazive testova, tipove grešaka i klasifikaciju. Puni stack trace, lokalne putanje, HTML odgovori i vrednosti zahteva nisu uključeni.

Legenda: TP = testni podatak/fabrika; ZO = zastarelo očekivanje; AU = autorizacija; TK = testna kompatibilnost/mock. Eksterna zavisnost nije potvrđen uzrok nijednog od 86. Tabela predstavlja dijagnozu u trenutku prvog pada; popravke su potvrdile dodatne UI regresije navedene niže.

| # | Test | Tip greške | Klasifikacija uzroka |
| ---: | --- | --- | --- |
| 1 | BasketballClipsTest::test_operator_can_create_basketball_without_football_api_records | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 2 | BasketballClipsTest::test_basketball_clip_title_uses_sportsdata_club_abbreviation | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 3 | BasketballClipsTest::test_basketball_requires_league_and_team_names with data set #0 | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 4 | BasketballClipsTest::test_basketball_requires_league_and_team_names with data set #1 | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 5 | BasketballClipsTest::test_basketball_requires_league_and_team_names with data set #2 | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 6 | BasketballClipsTest::test_basketball_rejects_the_same_home_and_away_team | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 7 | BasketballClipsTest::test_unknown_sport_is_rejected | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 8 | BasketballClipsTest::test_operator_can_edit_basketball_names_without_football_api_requests | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 9 | BasketballClipsTest::test_an_event_cannot_change_sport_after_creation | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 10 | BasketballClipsTest::test_operator_can_save_and_display_each_basketball_type with data set #0 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 11 | BasketballClipsTest::test_operator_can_save_and_display_each_basketball_type with data set #1 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 12 | BasketballClipsTest::test_operator_can_save_and_display_each_basketball_type with data set #2 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 13 | BasketballClipsTest::test_operator_can_save_and_display_each_basketball_type with data set #3 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 14 | BasketballClipsTest::test_operator_can_save_and_display_each_basketball_type with data set #4 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 15 | BasketballClipsTest::test_operator_can_save_and_display_each_basketball_type with data set #5 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 16 | BasketballClipsTest::test_operator_can_save_and_display_each_basketball_type with data set #6 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 17 | BasketballClipsTest::test_manual_clips_reject_types_from_another_sport with data set #0 | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 18 | BasketballClipsTest::test_manual_clips_reject_types_from_another_sport with data set #1 | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 19 | BasketballClipsTest::test_basketball_clip_review_accepts_basketball_types_and_scores_over_99 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 20 | BasketballClipsTest::test_clip_review_rejects_types_from_another_sport with data set #0 | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 21 | BasketballClipsTest::test_clip_review_rejects_types_from_another_sport with data set #1 | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 22 | ClipTimelineBroadcastTest::test_admin_cannot_subscribe_to_event_clips | HTTP 200 umesto 403 | AU: kanal dopušta adminu pristup uprkos ugovoru testa; bezbednosni propust |
| 23 | ClipTimelineBroadcastTest::test_event_detail_exposes_the_public_websocket_settings | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 24 | FinalHighlightStorageTest::test_operator_can_request_a_byte_range_from_a_remote_final_video | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 25 | FinishClipReplacementTest::test_new_finish_clip_replaces_old_only_after_video_is_ready | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 26 | FinishClipReplacementTest::test_clip_from_another_event_cannot_be_replaced | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 27 | MimirApiAuthenticationTest::test_valid_bearer_key_accepts_video_and_does_not_log_the_key | Assertion | TK: očekivanje jednog info loga, kod beleži dva |
| 28 | MimirTestModeTest::test_settings_show_disabled_mode_and_operator_can_enable_it | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 29 | MimirTestModeTest::test_operator_can_disable_mode_even_when_api_url_is_missing | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 30 | MimirTestModeTest::test_invalid_toggle_returns_422_without_changing_mode | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 31 | MimirTestModeTest::test_missing_api_url_prevents_enabling_mode_with_422 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 32 | MimirTestModeTest::test_measured_video_sends_twenty_distinct_non_overlapping_events_with_original_id_in_milliseconds | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 33 | OperatorClipRefreshTest::test_refresh_displays_a_new_clip_after_an_empty_list | HTML/podatak assertion | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 34 | OperatorClipRefreshTest::test_admin_cannot_refresh_operator_clips | HTTP 200 umesto 403 | AU: ruta dopušta adminu osvežavanje; razjasniti nameru dozvola |
| 35 | OperatorClipsTest::test_approving_clip_logs_mimir_json_with_received_recording_id_and_milliseconds | HTTP 500 / mock | TK: mock očekuje int; servisni potpis prima float |
| 36 | OperatorClipsTest::test_clip_card_title_uses_player_club_and_elapsed_stream_minute_for_both_mp4_halves | HTML/podatak assertion | ZO/TP: HTML ugovor ili vidljivost fixture podataka ne odgovara tekućem prikazu |
| 37 | OperatorClipsTest::test_operator_can_see_clip_details_in_modal | HTML/podatak assertion | ZO/TP: HTML ugovor ili vidljivost fixture podataka ne odgovara tekućem prikazu |
| 38 | OperatorClipsTest::test_operator_can_edit_clip_details_and_cut_points | HTTP 500 / mock | TK: mock očekuje int; servisni potpis prima float |
| 39 | OperatorEventCreationTest::test_operator_can_create_an_event_from_api_choices_and_an_owned_hls_stream | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 40 | OperatorEventCreationTest::test_operator_can_select_an_srt_stream_without_a_browser_playable_hls_stream | HTML/podatak assertion | ZO/TP: HTML ugovor ili vidljivost fixture podataka ne odgovara tekućem prikazu |
| 41 | OperatorEventCreationTest::test_operator_cannot_attach_another_operators_stream | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 42 | OperatorEventCreationTest::test_event_rejects_same_team_and_non_hls_stream | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 43 | OperatorEventCreationTest::test_event_is_not_created_when_selected_api_record_is_missing | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 44 | OperatorEventLiveScoreTest::test_event_header_and_score_endpoint_start_at_zero | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 45 | OperatorEventLiveScoreTest::test_score_uses_goal_snapshots_and_ignores_replays_shorts_and_declined_goals | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 46 | OperatorEventLiveScoreTest::test_declining_a_goal_removes_it_from_the_score | Assertion | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 47 | OperatorEventMp4Test::test_manual_clip_saves_pivot_relative_to_final_video | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 48 | OperatorEventMp4Test::test_manual_clip_is_queued_and_can_be_checked_without_reloading_the_event | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 49 | OperatorEventMp4Test::test_football_event_shows_new_mimir_types_in_clip_selector | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 50 | OperatorEventMp4Test::test_failed_background_cut_is_not_shown_as_approved | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 51 | OperatorEventMp4Test::test_live_stream_cut_uses_the_same_background_flow | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 52 | OperatorEventMp4Test::test_operator_can_create_an_event_with_mp4_halves_without_hls | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 53 | OperatorEventMp4Test::test_operator_can_attach_two_mp4_halves_and_choose_them_on_event_page | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 54 | OperatorEventMp4Test::test_operator_can_attach_received_mimir_ts_playlist_to_event | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 55 | OperatorEventMp4Test::test_manual_cut_archives_selected_second_half_mp4 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 56 | OperatorEventMp4Test::test_manual_cut_rejects_an_mp4_from_another_event | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 57 | OperatorEventMp4Test::test_failed_mp4_cut_does_not_approve_or_log_a_clip | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 58 | OperatorEventMp4Test::test_manual_cut_rejects_rating_outside_one_to_ten | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 59 | OperatorEventPlayersTest::test_player_suggestions_follow_the_selected_event_team | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 60 | OperatorEventRecordingTest::test_operator_can_seek_through_a_saved_recording with data set #0 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 61 | OperatorEventRecordingTest::test_operator_can_seek_through_a_saved_recording with data set #1 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 62 | OperatorEventRecordingTest::test_range_outside_the_saved_recording_returns_416 | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 63 | OperatorEventRecordingTest::test_event_opens_the_saved_recording_and_keeps_the_live_source_available | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 64 | OperatorEventRefreshTest::test_refresh_displays_a_new_event_after_an_empty_list | HTML/podatak assertion | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 65 | OperatorEventRefreshTest::test_load_more_preserves_period_team_and_sorting | HTML/podatak assertion | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 66 | OperatorEventRefreshTest::test_refresh_detects_changed_event_data_even_when_its_timestamp_is_unchanged | HTML/podatak assertion | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 67 | OperatorEventRefreshTest::test_admin_cannot_refresh_operator_events | HTTP 200 umesto 403 | AU: ruta dopušta adminu osvežavanje; razjasniti nameru dozvola |
| 68 | OperatorEventsTest::test_operator_can_open_event_detail_page | HTML/podatak assertion | ZO/TP: HTML ugovor ili vidljivost fixture podataka ne odgovara tekućem prikazu |
| 69 | OperatorEventsTest::test_combo_clip_with_saved_context_can_open_in_the_event_editor | HTTP 409 | TP: nevalidan sintetički MP4 kontekst daje 409 |
| 70 | OperatorEventsTest::test_admin_can_connect_an_hls_stream_to_an_event | HTTP 302 | ZO: admin ruta sada preusmerava na stranicu kreiranja |
| 71 | OperatorEventsTest::test_precise_cut_immediately_creates_an_approved_clip_on_the_event | HTML/podatak assertion | ZO/TP: HTML ugovor ili vidljivost fixture podataka ne odgovara tekućem prikazu |
| 72 | OperatorEventsTest::test_operator_can_stream_an_archived_clip_but_guest_cannot | HTML/podatak assertion | ZO/TP: HTML ugovor ili vidljivost fixture podataka ne odgovara tekućem prikazu |
| 73 | OperatorStreamsTest::test_live_manager_sees_four_monitor_slots_with_only_own_playable_streams | HTML/podatak assertion | TP: monitoring događaj nije dodeljen live_manager nalogu |
| 74 | ScoreboardSyncTest::test_operator_synchronizes_the_scoreboard_from_a_live_frame | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 75 | ScoreboardSyncTest::test_unreadable_clock_does_not_replace_the_last_synchronization | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 76 | ScoreboardSyncTest::test_basketball_checks_both_scoreboard_positions | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 77 | ScoreboardSyncTest::test_event_page_restores_the_saved_scoreboard_anchor | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 78 | StreamcutCallbackTest::test_main_and_replay_appear_in_operator_views_while_short_stays_hidden | HTML/podatak assertion | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 79 | StreamcutContextTest::test_operator_gets_context_and_approval_exports_selected_interval | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 80 | StreamcutHlsArchiveTest::test_approval_can_export_mp4_from_saved_hls_segments | HTTP 404 | TP/ZO: nedostaje dodela; potom zastareo atribut HLS editora |
| 81 | StreamcutKickoffTest::test_operator_sends_each_half_kickoff_once_with_stream_seconds | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 82 | StreamcutKickoffTest::test_operator_sends_the_current_hls_frame_as_utc_time | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 83 | StreamcutKickoffTest::test_second_half_cannot_be_sent_before_first_half | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 84 | StreamcutKickoffTest::test_event_page_offers_the_next_half_in_the_timeline | HTTP 404 | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 85 | StreamcutKickoffTest::test_kickoff_is_not_sent_without_a_started_job_or_when_api_fails | Nema validacionih grešaka (zahtev odbijen) | TP: testni podatak nema operatorsku dodelu; autorizacija vraća prazan prikaz ili 404 |
| 86 | SyncSrtDvrTest::test_unknown_port_is_rejected_before_any_upload | CLI izlaz 0 umesto 1 | ZO: port 10025 je sada validan feed |

## Završna stabilizacija

Odobrena pravila: administrator sam kreira utakmice; Live Manager isključivo prati eksplicitno dodeljene streamove i ne dodaje izvore. Zaostala operatorska dodela ne daje Live Manager-u operatorsko pravo. Vlasnik je dodatno potvrdio da globalni Mimir test režim uključuje i isključuje samo administrator.

| Lokalna provera | Komanda ili postupak | Rezultat |
| --- | --- | --- |
| Kompletan PHP suite | `set APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= && php artisan test --compact --log-junit storage/logs/cq003-final-verified.xml` | 387 prolaza, 0 neuspeha, 0 preskakanja, 11348 assertions |
| Node | `node --test --test-timeout=5000 tests/Js/*.test.js tests/Unit/*.test.js` | 24/24 prolaza |
| Media Engine PHP | `vendor/bin/phpunit tests/Unit/MediaEngineClientTest.php tests/Feature/MediaEngineReservationTest.php tests/Feature/MediaEngineProxyOriginalExportTest.php tests/Feature/MediaEngineLongSignalTest.php tests/Feature/ClipArchiveCopyTest.php` | 25/25 prolaza, 8618 assertions |
| Media Engine HTTP fixture | `python tests/test_media_engine_http_fixture.py` | 2/2 prolaza |
| Frontend | `npm run build` | Prolaz |
| Čiste migracije | `set "DB_CONNECTION=sqlite" && set "DB_DATABASE=:memory:" && php artisan migrate:fresh --database=sqlite --env=testing --no-interaction` | Prolaz; SQLite `:memory:` potvrđen preko `config:show` |

Za Media Engine PHP i HTTP testove lokalno je generisan isključivo sintetički signal komandom `python tests/generate_media_engine_signal.py storage/app/media-engine-validation-004`. Fajlovi su u ignorisanom lokalnom `storage` direktorijumu. Puni suite bez tog signala imao je 384 prolaza i dva postojeća preskakanja; završni prolaz ga uključuje i nema preskakanja.

### Razrešeni uzroci početnih neuspeha

- **Autorizacija i testni podaci:** Operatorima su u testovima dodeljeni samo imenovani događaji. Pomoćna metoda `actingAsAssignedOperator` više ne dodeljuje sve događaje iz baze. Live Manager ima pristup samo monitoringu, profilu i sopstvenim monitoring kanalima; direktne operator, clip, playback, stream i administratorske rute su zabranjene. Negativni testovi obuhvataju zaostalu operatorsku dodelu, tuđi događaj/klip, privatni broadcast kanal, kompanijsko članstvo i istekao nalog.
- **Kreiranje utakmica:** Testovi kreiranja i validacije koriste administratorski tok. Operator i uz postojeći stream dobija 404 za kreiranje, a nad izričito dodeljenom utakmicom zadržava uređivanje i obradu klipova.
- **Prikaz i playback:** Editor ponovo učitava sačuvani HLS kontekst, arhivirani klip i direktni MP4 izvor. Administratorska lista događaja ponovo ima formu „Sačuvaj izvor”. `StreamcutHlsArchiveTest` prolazi bez stvarnog Media Engine adaptera.
- **Mimir i liste:** Test razlikuje dva bezbedna Mimir log zapisa (`received`, `accepted`), bez API ključa u zapisu. Mimir tipovi su ponuđeni u editoru. Testovi osvežavanja lista koriste eksplicitne dodele i potvrđuju administratorski pristup.
- **Zastareli testni ugovori:** Ažurirani su selektor timeline markera, naziv košarkaške asistencije, fixture sa ručno nedefinisanim minutom za proveru MP4 fallback-a i mock za postojeći HLS proxy rezultat. Sintetički nevalidan MP4 više se ne šalje kroz pravi proxy u testu povezivanja editora.
- **SRT/DVR i fabrika:** Nepoznati port je 10028 uz odobrenje vlasnika; 10025 je validan feed. Problem `UserFactory/company_id` nije reprodukovan u završnom suite-u.

## Potvrđena matrica dozvola

| Uloga i uslov | Kreiranje utakmice | Monitoring i stream | Operatorov editor i klipovi | Globalni Mimir režim |
| --- | --- | --- | --- | --- |
| Administrator u važećem periodu | Da | Administratorski pregled i dodela | Svi događaji i klipovi | Da |
| Operator ili stream_operator u važećem periodu | Ne | Sopstveni operatorski izvori; samo eksplicitno dodeljeni događaji | Samo eksplicitno dodeljeni događaji | Ne |
| Live Manager sa monitoring dodelom | Ne | Samo dodeljeni monitoring slotovi i njihovi privatni kanali; ne dodaje izvor | Ne, čak ni uz zaostalu operatorsku dodelu | Ne |
| Bilo koja uloga van perioda važenja | Ne | Ne | Ne | Ne |

Kompanijsko članstvo ne daje događaj ili kanal. Live Manager zadržava sopstveni profil i odjavu. Pristup se proverava na serveru, ne samo u navigaciji.

## Otvoreni rizici za nezavisnu reviziju

- `public/live-preview` je javna putanja van Laravel autorizacije. Produkciona zaštita na web serveru ili CDN-u nije proveravana u CQ-003; ne treba je podrazumevati.
- Testovi sa sintetičkim HLS/MP4 podacima potvrđuju aplikacioni tok, ali ne zamenjuju proveru stvarnog produkcionog signala. Media Engine Contract 2.0, pravi adapter i produkcioni driver nisu menjani.
- Draft PR i GitHub Actions moraju ostati zeleni pre spajanja. CQ-003 ne obuhvata merge ni deployment.
