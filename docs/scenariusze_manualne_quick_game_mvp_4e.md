# Scenariusze manualne — Quick game MVP

Źródło: [`product.md`](product.md). Regresja: [`instrukcja_testerow_mvp_v1.md`](instrukcja_testerow_mvp_v1.md).

---

## A. Quick game online — 2 graczy, `each_own`

1. Dwóch znajomych loguje się na mobile.
2. Host: **Quick game online** → utwórz lobby → zaproś znajomego.
3. Znajomy: Zaproszenia → dołącz → **Gotowy**.
4. Host: format gry (domyślnie **501 · do 2 legów**) → tryb **Każdy na swoim** → **Rozpocznij**.
5. Obaj widzą ten sam stan (FFA sync); każdy wpisuje tylko w swojej turze.
6. Dokończ mecz zgodnie z formatem — w bazie: `quick_game_ffa_sessions`, `quick_games`, `quick_game_results`.
7. Opcjonalnie: achievement (np. 180) trafia przez `POST /api/quick-game/update` z `gameId`.

**Oczekiwane:** brak rozjazdu tur; koniec meczu na obu telefonach jednocześnie.

---

## B. Quick game online — 4 graczy, `one_device`

1. Lobby 4 znajomych, tryb **Jedno urządzenie**.
2. Host wpisuje wszystkich; pozostali tylko podglądają.
3. Sprawdź rotację openera: leg 1 → A, leg 2 → B (nie zwycięzca poprzedniego lega).
4. Wynik w statystykach wszystkich uczestników.

---

## C. Trening — offline (bez internetu)

1. Wyłącz Wi‑Fi / dane na telefonie (lub tryb samolotowy).
2. **Trening** → 4 graczy, imiona lokalne, format (np. 501 · do 2 legów) → **Rozpocznij**.
3. Bull modal → rozegraj mecz na jednym telefonie.
4. Po meczu: komunikat „Wynik nie został zapisany”.
5. Włącz internet — brak nowego rekordu w `quick_games`.

---

## C2. Trening — format wielosetowy (opcjonalnie)

1. **Trening** → format np. **501 · 2 sety · 2 legi/set**.
2. Wygranie lega zwiększa licznik w secie; po 2 legach w secie — +1 set, reset legów.
3. Mecz kończy się po 2 wygranych setach; wynik nie jest zapisywany.

---

## D. Trening — z internetem (bez zapisu)

1. Zalogowany użytkownik, internet włączony.
2. **Trening** (nie Quick game online) → 2 graczy → mecz.
3. Po meczu brak wpisu w statystykach / historii quick game.

---

## E. Regresja — lobby MVP

- Invite nie-znajomego → błąd.
- Dołączenie bez zaproszenia → błąd.
- 9. gracz → błąd.
- Brak kodów lobby (tylko zaproszenie).

---

## F. Turniej (regresja po kroku 3)

- Tablet: lock → scoring API → tabela grupy / playoff.
- Pełna checklista: [`scenariusze_manualne_turniej_mvp.md`](scenariusze_manualne_turniej_mvp.md).

---

## G. Presence — `each_own`, banner na ekranie meczu

1. Rozpocznij mecz **2P each_own** (scenariusz A).
2. Na telefonie gracza B: zminimalizuj aplikację na ~30 s (symulacja utraty połączenia) albo wyłącz Wi‑Fi na chwilę.
3. Na telefonie gracza A: banner **„Czekamy na powrót: …”** (status `disconnected` w `ffa.state` / presence).
4. Na telefonie B (bez sieci): banner **„Brak połączenia — wynik wyślemy po powrocie.”**
5. Przywróć połączenie B — status wraca do `connected`, banery znikają.

**Oczekiwane:** presence w stanie FFA i na kanale WS; bez fałszywego walkovera przy krótkim disconnect.

---

## G2. Timeout tury — auto-`left` po ~6 min (`each_own`)

1. Mecz **2P each_own**; tura gracza B.
2. B traci połączenie / minimalizuje apkę; A zostaje online (heartbeat działa).
3. A widzi baner „Czekamy na powrót…”.
4. Po **~6 min** bez powrotu B: serwer oznacza B jako `left` → walkower dla A (jak scenariusz H).
5. Wariant **3P**: po timeoutcie jednego gracza na turze mecz **trwa** (gracz wypada z rotacji); walkower dopiero gdy zostanie &lt; 2 aktywnych.

**Oczekiwane:** auto-`left` tylko gdy **co najmniej jeden** inny gracz jest `connected`. Gdy wszyscy są offline — bez walkowera (patrz G3).

---

## G3. Abort — wszyscy offline ~15 min

1. Mecz **2P lub 3+ each_own** w trakcie.
2. Wszyscy tracked gracze tracą połączenie (status `disconnected`, brak heartbeatu).
3. Po **~15 min**: sesja → `aborted`, lobby usunięte (jak host abort); brak wyniku / brak `active-match`.
4. Cron `quick-game:reconcile-ffa-presence` (co 5 min) albo `GET /ffa/state` odżywiają reconcilację.

**Oczekiwane:** porzucona gra nie wisi w nieskończoność; bez przyznawania walkowera „na ślepo”.

---

## H. Walkower 2P — gracz opuszcza mecz (`left`)

1. Mecz **2P each_own** w trakcie (np. po pierwszej turze).
2. Gracz B: wyjdź z ekranu scoringu przyciskiem opuszczenia / akcją wysyłającą `status: left` na `POST .../ffa/presence`.
3. Gracz A: mecz kończy się na korzyść A (walkover); oba telefony widzą zakończenie.
4. Po zapisie wyniku: brak aktywnego meczu w `GET /api/quick-game/active-match` dla B.

**Oczekiwane:** tylko **2 graczy + each_own** — przy `left` natychmiastowy walkover; przy 3+ graczach inna logika (kontynuacja / forfeit po dwóch `left`).

---

## I. Powrót do trwającego meczu

1. Rozpocznij mecz **2P each_own**, nie kończ go.
2. Gracz A: wróć na ekran główny (`Home`) — banner **„Wróć do meczu”** (lub równoważny).
3. Tap → ponowne wejście w ten sam lobby / stan FFA.
4. Po scenariuszu H (walkover / koniec): banner **nie** pojawia się ponownie.

**Oczekiwane:** źródło prawdy = `GET /api/quick-game/active-match`, nie stary wpis w AsyncStorage po `left`.
