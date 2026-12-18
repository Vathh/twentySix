# Do następnego update’u

Bufor zmian od ostatniego wydania (AAB / pull na serwerze).  
**CIASTO** dopisuje tu bullet’y na koniec dnia. **UPDATE** przenosi je do [`CHANGELOG.md`](CHANGELOG.md) i czyści tę listę.

Format jednej linii: `- [web|mobile|api|process] krótki opis po polsku (co zauważysz)`.

## Do następnego update’u

- [web] Centrum gry `/graj`: hub Graj, wolna gra, szybka gra FFA (lobby + scoring one_device/each_own), mecze ligowe, trening strukturalny; zaproszenia → redirect do gry w przeglądarce
- [web] Ćwiczenia biblioteki w `/graj/trening`: pełny przebieg (zegar, cele, wpisywanie lotek) zamiast ręcznego wpisu wyniku
- [web] Wyzwania w `/graj/trening`: start, kolejne ćwiczenia i zapis wyniku zamiast błędu API po wejściu z katalogu
- [web] Zegary i singielki w treningu: po pierwszej trójce znowu widać kolejne cele na karuzeli
- [web] Trening: Scoring 65 pokazuje ostatnie podejście, a pad lotek ma osobno zielony i czerwony środek
- [web] Przyciski główne: ciemne tło, bursztynowa ramka i tekst zamiast pełnego złotego wypełnienia
- [web] Nav atmosphere (tarcza): na home i katalogu gościa oraz na stronach zalogowanego; miękka maska / dalsza perspektywa
- [web] Responsywność telefon: overlay menu + friends drawer, historia jako karty, taby turnieju scroll, wygodniejsze formularze admina
- [web] Home na telefonie: kolejność wyzwanie → cześć → nadchodzące → Z bańki → gdzie gram → historia; „Załaduj starsze” zamiast infinite scroll
- [web/api] Tablica „Z bańki”: partie po 10 wpisów (cursor)
- [web] Landing + home: podmiana placeholderów na realne zdjęcia (hero, apka, turnieje, atmosphere nav, promo Kartkówka 16:9)
- [web/mobile] Organizacja: w UI „Członkowie” zamiast „skład / powiązani użytkownicy”
- [web] Landing gościa: hero Match Night, sekcje turnieje/apka, live highlights
- [web] Auth (login / rejestracja / hasło / weryfikacja): branding Match Night
- [web] Home zalogowanego: layout Split — Nadchodzące, historia meczów, Gdzie gram + tablica; APK w stopce
- [web] Home: promo strip „Kartkówka z darta”; watermark tarczy; live pulse; skin dnia turnieju / okna ligowego
- [web] Nav zalogowanego: bez „Strona główna”, badge zaproszeń, sędziowanie w Konto; grafika atmosphere jako tło nava na home
- [web] Kolor organizacji (fiolet `#a78bfa`) jako token `--color-entity-organization` / mobile `entityOrganization`
- [web/api/mobile] Gdzie gram: bez zakończonych turniejów; widać też oczekujące zgłoszenia dołączenia
- [web] Dev Jump: `/dev/screen-map` (local) + link w stopce
- [mobile] Dev Jump: Konto → Dev · Mapa ekranów (`__DEV__`)
- [process] Mapa ekranów: `docs/screen-map.json` (+ sync do mobile)
- [process] Rytuał CIASTO (koniec dnia) i UPDATE (wydanie)
- [mobile] Home zalogowanego: powitanie, watermark tarczy, mocniejszy empty state tablicy
- [mobile/api] Home: pilne skróty (aktywny mecz FFA, zaproszenia) — `GET /api/home/brief`
- [web] Centrum gry `/graj`: wygląd Match Night — hero, kafelki trybów, lobby, katalog i szczegóły ćwiczeń
- [web] Scoring w `/graj`: ta sama klawiatura co sędziowanie (Check, Zostało, Undo)
- [web] Ćwiczenia: Przerwa zatrzymuje timer; warianty Zegara i Bob’s 27 zgrupowane jak w aplikacji
- [web] Lobby wolnej i szybkiej gry: kolejność zawodników drag-and-drop oraz „Kolejność losowa”
- [web] Landing gościa: nowe hasła hero, turniejów i aplikacji
