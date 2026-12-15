# Do następnego update’u

Bufor zmian od ostatniego wydania (AAB / pull na serwerze).  
**CIASTO** dopisuje tu bullet’y na koniec dnia. **UPDATE** przenosi je do [`CHANGELOG.md`](CHANGELOG.md) i czyści tę listę.

Format jednej linii: `- [web|mobile|api|process] krótki opis po polsku (co zauważysz)`.

## Do następnego update’u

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
