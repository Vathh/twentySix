# Match Night — kierunek wizualny twentySix

Źródło ustaleń z wątku polishu wyglądu (marzec 2026 / kontynuacja).  
**Dla agentów:** ten plik jest kanonem dalszych prac wizualnych (web + mobile). Nie kopiować autodarts — to tylko odniesienie **poziomu** wrażenia (nowocześnie, profesjonalnie).

Powiązane: [`product.md`](product.md) (marka **twentySix**, logo **26**), [`NEXT_STEPS.md`](NEXT_STEPS.md).

---

## Cel

Użytkownik ma mieć poczucie kontaktu z dopracowanym, żywym produktem darterskim — nie „działającym MVP w ciemnym boxie”.

**Wizja:** *Match Night* — wieczór meczowy w klubie: kontrolowany mrok, ciepły amber jak światło nad tarczą, ostra czytelność wyniku, dużo powietrza, zero clutteru.

---

## Zasady (twarde)

- Brand: **twentySix** w UI/tekście; **26** tylko jako logo/ikona.
- Default motyw: **Arena Dark** (charcoal + amber). Purple Night = wariant, nie default.
- Amber (`#F59E0B`) = akcent produktu / tury / per-dart. Zielony = live / sukces. Czerwony = błąd / bust.
- Unikać: neon glow, fioletowych AI-gradientów, generycznego SaaS-clutteru, kopiowania layoutu autodarts, stockowych „sportowców do kamery”.
- Bez fałszywych social proof / pricing stripów „na siłę”.
- Web i mobile mają mówić **tym samym** językiem Match Night.
- Najpierw produkt na ekranie (scoring), potem zdjęcia, potem landing — nie pokazywać na landingu słabego UI.

---

## Kolejność prac (ustalona)

| Faza | Co | Status |
|------|-----|--------|
| **0** | Polish ekranu meczowego **mobile** (X01 / Counter / Stats / Settings / FFA) | **Zrobione** (mobile `main`, m.in. 1.0.24) |
| **1** | Sesja zdjęciowa (hero + apka + turniej/live) | **Do zrobienia** — czeka na właściciela |
| **2** | Web: system wizualny + runtime motywy + landing gościa + shell (header/auth/footer) | **W toku** — landing gościa na placeholderach (`public/images/landing/*`) |
| Później | Reszta mobile (lobby, feed, profil) tym samym językiem | Poza tą falą |

---

## Faza 0 — Mobile scoring (zrobione — nie cofać bez powodu)

### Zakres ekranów

- Wspólny silnik X01: `X01GameScoringScreen` + `Counter` — training / quick / tournament / league X01.
- Inne typy gier (cricket itd.) — osobne ekrany; nie mieszać w tej fali.
- H2H turniej 2P: opcjonalna tabelka wizyt `H2hLegVisitTable` (`showLegVisitTable`).

### Kluczowe pliki

- `twentysix-mobile/components/Game/Counter.jsx`
- `twentysix-mobile/components/Game/H2hLegVisitTable.jsx`
- `twentysix-mobile/components/Game/X01GameScoringScreen.jsx`
- `twentysix-mobile/components/Game/GameScoringScreen.styles.js`
- `twentysix-mobile/components/Game/FfaScoringShell.jsx`
- `twentysix-mobile/components/Game/Stats.jsx`, `StatsRow.jsx`, `StatsTitleRow.jsx`
- `twentysix-mobile/components/Core/Settings.jsx` (w kontekście meczu)
- Palety: `theme/palettes/arenaDark.js`, `purpleNight.js` (`perDartAccent` = amber)

### Ustalenia UX / UI (mobile)

1. **Hierarchia:** remaining = bohater; legi/sety/nazwy = spokojny kontekst.
2. **Wskaźnik tury (H2H 2P):** animowany chevron **V** (`chevron-down`) nad aktywnym licznikiem (`throwerSlide`), nie dimowanie panelu / paski.
3. **FFA 3–8:** bez V; amber highlight wiersza aktywnego; helper-slot; wolny smooth scroll do aktywnego; bez chevrona FFA.
4. **Taby** Wynik / Statystyki / Ustawienia — segment produktu; Stats/Settings w tym samym języku wizualnym.
5. **Per-dart:** suma wizyty w UI; accent amber; sync online dopiero po domknięciu wizyty (3 lotki / bust / checkout) — logika bez zmian.
6. **Race label:** FIRST TO / BEST OF przez `matchFormat` helpers.
7. **H2H tabelka wizyt (telefon):**
   - gęstsze wiersze (`dense`);
   - widoczne **dokładnie 2 najnowsze** wiersze (stała wysokość); starsze przez scroll w dół;
   - dane z `buildH2hLegVisitRows` są **najnowsze na górze** → trzymać `scrollTo({ y: 0 })`, **nie** `scrollToEnd`;
   - layout: więcej flexa na licznik niż na numpad; bez pustej luki między średnimi a „Wprowadź wynik” / Check / Left;
   - V nie wchodzi w cyfry remaining (rail + rozmiar ikony).
8. **Flash web** (osobna reguła): komunikaty success/error = toast, nie banery w treści.

### Czego nie robić przy dalszym polishu scoringu

- Nie zmieniać logiki gry / API / transportów „przy okazji UI”.
- Nie robić osobnych ścieżek 2P vs 3+ w sync online.
- Nie wracać do `maxHeight: '42%'` na tabelce wizyt (robiło lukę nad klawiaturą).

---

## Faza 1 — Brief assetów (właściciel dostarcza)

Bez stocku. Landing domykamy na realnych ujęciach.

### 1. Hero — atmosfera (wymagane)

- Tarcza / oche / światło nad boardem / klub wieczorem.
- Ciemno, ciepło; bez ludzi „do kamery” (ew. sylwetka / ręce / lotki).
- Landscape ~**2400–3200 px**; JPG/WebP.
- Bonus: wariant ciemniejszy pod overlay tekstu.

### 2. Produkt — scoring w apce (wymagane)

- Telefon lub tablet z **aktualnym** UI scoringu twentySix (po Fazie 0).
- Czytelny remaining, amber, bez prześwietlenia.

### 3. Produkt — turniej / live / sędziowanie (wymagane)

- Tablet sędziowski, tablica, live w sali lub kontekst turnieju.

### 4. Opcjonalnie

- Crop pod mobile hero; krótki cichy loop wideo atmosfery.

**Format:** ciemna/neutralna scena; właściciel wrzuca pliki → agent podłącza pod landing (nie blokować wcześniejszych prac systemowych tokenów, jeśli idą równolegle).

**Tymczasowe placeholdery (do podmiany 1:1):**

| Slot | Plik |
|------|------|
| Hero | `public/images/landing/hero-placeholder.jpg` |
| Turniej / live | `public/images/landing/tournament-placeholder.jpg` |
| Apka | `public/images/landing/app-placeholder.jpg` |

---

## Faza 2 — Web (do zrobienia)

### 2a. System wizualny Match Night

- Typografia: wyrazista, celowa — nie domyślny Inter/system stack na landingu/hero.
- Rytm, powierzchnie (bg / elevated), border soft, motion 2–3 celowe (nie noise).
- Tokeny spójne z `resources/css/themes/arena-dark.css` i mobile `arenaDark.js`.
- First viewport landingu = **jedna kompozycja** (brand, jedna obietnica, CTA, dominant visual) — nie dashboard.

### 2b. Runtime motywy

Dziś zmiana motywu ≈ podmiana `@import` + rebuild. Cel:

- `data-theme` w runtime: `arena-dark` (default), `purple-night`, **`slate-signal`** (nowy wariant trial do porównania).
- FOUC-safe: early script + `localStorage`.
- UI wyboru (np. ustawienia / picker) — bez ryzyka zepsucia defaultu.

### 2c. Landing gościa

- Prawdziwy first impression: brand, jedna mocna obietnica, 1–2 CTA, atmosfera (hero z Fazie 1).
- Sekcje pod foldem: turnieje / live / organizacje / aplikacja — treść konkretna pod twentySix.
- **Zalogowany home (`feed`)** — bez zmiany struktury w tej fali (tylko ewentualnie drobny shell).

### 2d. Shell

- Header, login/register, footer — ta sama jakość co landing.
- Głębokie ekrany admina/turnieju **nie** są priorytetem 1:1 w tej fali (działa > wow), chyba że po landingu będzie druga fala.

### Kluczowe miejsca w kodzie web

- `resources/views/pages/home.blade.php` + partials home
- `resources/views/layouts/` (app, header, footer)
- `resources/css/app.css`, `resources/css/themes/arena-dark.css`, `purple-night.css`
- Auth: login/register blades

---

## Sukces (Definition of Done)

- [x] Ekran meczowy mobile na screenshocie wygląda jak produkt, nie prototyp.
- [ ] Są 3 assety (hero + apka + turniej/live) gotowe do landingu.
- [~] Landing gościa = kompozycja Match Night (placeholdery w `public/images/landing/`; podmiana na realne zdjęcia).
- [ ] Runtime wybór motywów działa bez FOUC; default Arena Dark.
- [ ] Header + auth + footer nie spadają wizualnie względem landingu.
- [ ] Web i mobile spójne kolorem/językiem (amber, charcoal, rytm).

---

## Poza zakresem tej fali

- Redesign całego mobile (lobby, feed, profil) — później.
- Krykiet / inne tryby turniejowe.
- Deploy / EAS — tylko na prośbę właściciela.
- Self-update APK — patrz `NEXT_STEPS.md`.

---

## Notatki dla kolejnego agenta

1. Czytaj ten plik + `product.md` przed UI landingu / motywów.
2. Faza 0 jest na `main` mobile — przy webie **nie** zaczynaj od przebudowy Countera, chyba że bug/regresja.
3. Assetów nie zastępuj stockiem; brakuje → poproś użytkownika wg briefu Fazie 1.
4. Plan Cursor `web_look_polish` był roboczy; **kanon = ten dokument w repo**.
