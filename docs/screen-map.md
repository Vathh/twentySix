# Mapa ekranów twentySix

Jedno miejsce, żeby szybko zobaczyć **jakie mamy widoki** i **jak do nich wejść** (web + mobile).

| Szybki podgląd | Gdzie |
|----------------|-------|
| Dane (źródło prawdy) | [`screen-map.json`](screen-map.json) |
| Web Dev Jump | `/dev/screen-map` — **tylko `local`** (link też w stopce) |
| Mobile Dev Jump | Konto → **Dev · Mapa ekranów** — tylko build `__DEV__` |
| Kopia JSON w mobile | `twentysix-mobile/helpers/dev/screen-map.json` (trzymaj w sync z tym plikiem) |

Przewodnik produktowy (flow ze zrzutami): [`przewodnik.md`](przewodnik.md).

---

## Jak utrzymywać

1. **Nowy ekran / route** → nowy wpis w `screen-map.json` **w tym samym PR**.
2. Sync do mobile: `npm run sync:screen-map` (z backendu lub mobile), albo rytuał **CIASTO** na koniec dnia.
3. Pola:
   - `id` — stabilne (np. `MOB-QG-LOBBY`), nie zmieniaj przy rename tytułu
   - `platform` — `web` | `mobile`
   - `group` — sekcja w UI mapy
   - `route` / `screen` — URL albo nazwa React Navigation
   - `entry` — jak użytkownik dochodzi naturalnie
   - `jumpable` — czy Dev Jump może otworzyć bez parametrów
   - `params_required` — szczegóły / ID w params (bez ślepego jump)

Nie mapuj osobno każdego `POST` — tylko **widoki**, które ktoś ogląda.

---

## Skrót architektury nawigacji

### Web

- Router: `routes/web.php`
- Panel użytkownika, organizacje, turnieje, live/overlay, `/graj/*`, `/referee/*`, `/admin/*`
- Dev: `/dev/*` wyłącznie w `local`

### Mobile (`pages/Screens.jsx`)

| Tryb auth | Nawigacja |
|-----------|-----------|
| Gość | Root stack: Home, login, quick game, scoring… |
| User (konto) | Taby: ukryty Home (tablica), Graj, Rozgrywki, Znajomi (panel), Zaproszenia, Konto + root `GameScoring` |
| Sędzia (kod turnieju) | Root: `GameList` → `GameScoring` |

Źródło nazw ekranów: `Stack.Screen name="…"` w `Screens.jsx`.

---

## Grupy (orientacyjnie)

**Web:** Core, Auth, Legal, Konto, Gracze, Graj, Rozgrywki, Ligi, Mecze, Sędziowanie / QR, Admin, Dev  

**Mobile:** Guest, Core, Graj, Trening, Turniej, Rozgrywki, Społeczność, Mecze, Konto, Sędziowanie, Dev  

Pełna lista z polami: otwórz JSON albo Dev Jump.
