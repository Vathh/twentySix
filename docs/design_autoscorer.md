# Autoscórer twentySix — ustalenia (design kickoff)

Status: ustalenia przed implementacją  
Data: 2026-03-02  
Kontekst rozmowy: pomysł własnego autoscoringu z 3 kamer, bez zależności od Autodarts/Scolia

## Cel

Zbudować **osobny program (Autoscórer)**, który:

1. Na podstawie obrazu z **3 kamer** skierowanych na tarczę wykrywa, gdzie wbiły się lotki.
2. Określa segment / wynik (np. `T20`, `D16`, `Bull`, miss).
3. Emituje eventy do **twentySix** (lub najpierw lokalnego debug UI).

Autoscórer **nie** implementuje reguł X01/FFA (remaining, bust, legi) — to zostaje w twentySix.  
Autoscórer mówi tylko: *co trafione* i *kiedy wizyta się domyka* (takeout / clear).

## Świadoma decyzja: własne CV, nie bridge do Autodarts

Istnieją mosty typu Autodarts → N01 (np. userscript z dartrzeszow.pl), które:

- **nie** robią detekcji same,
- czytają lokalne API Autodarts i wpychają wynik do innej apki.

To jest zależne od Autodarts i może kolidować z ich ToS przy szerszym/komercyjnym użyciu.

**Ustalenie:** budujemy **własny** silnik detekcji. twentySix nie opiera scoringu na Autodarts.

## Setup sprzętowy (założenia)

- **3 kamery** wokół tarczy, rozstaw **około 120°** (azymuty nie muszą być idealne).
- Montaż na typowym stelażu kamerkowym; równa odległość od środka pomaga, nie musi być laboratoryjna.
- **Kalibracja per instalacja** — wybacza niedokładny montaż.
- Po kalibracji kamery muszą być **stabilne** (ruch = ponowna kalibracja).
- **LED wokół tarczy** — standard; zakładamy dobre, równe oświetlenie.
- Standardowa tarcza sisal (classic black/white/red/green).

## Architektura logiczna

```text
3 kamery
  → grabber klatek
  → kalibracja (homografia: piksele → płaszczyzna tarczy)
  → detekcja nowej lotki (różnica względem tła / poprzedniego stanu)
  → lokalizacja tipu na każdej kamerze
  → triangulacja / przecięcie na płaszczyźnie → (x, y)
  → mapa segmentów (kąt + promień) → T20 / D16 / bull / miss
  → logika wizyty (1–3 lotki, takeout, bounce-out)
  → eventy → twentySix (później) / lokalny podgląd (MVP)
```

### Kontrakt eventów (roboczy, wzorowany na sensownych bridge’ach)

```json
{ "type": "dart-thrown", "segment": "T20", "score": 60, "coords": { "x": 0.12, "y": -0.81 } }
{ "type": "turn-committed", "darts": ["T20", "S5", "D16"], "total": 97 }
{ "type": "turn-cleared" }
```

Integracja z 26 = cienki adapter mapujący te eventy na istniejące API scoringu (wizyty / FFA / tablet), **nie** wpinanie CV do mobilki.

## Stack technologiczny (ustalony kierunek)

| Warstwa | Wybór |
|---|---|
| Język (MVP) | Python |
| CV | OpenCV |
| Numeryka | NumPy (/ SciPy) |
| Kamery | `cv2.VideoCapture` / GStreamer |
| Runtime | PC lokalnie przy tarczy (Windows-first OK); później ewentualnie mini-PC / Pi |
| API / podgląd | lokalny HTTP/WebSocket + debug overlay |
| ML / AI | **nie jako fundament** |

### AI — decyzja

- **Rdzeń bez trenowania modelu:** klasyczne CV + geometria tarczy.
- AI (mały detektor tipów, np. ONNX) dopiero **faza 2**, jeśli klasyczne CV nie ogarnia kontrastu / ciasnych grup.
- Nie opierać live scoringu na dużych foundation modelach (SAM itd.).
- Scoring segmentu zawsze z **matematyki tarczy**, nie z klasyfikatora „to jest 60”.

## Zakres MVP vs później

### MVP (pierwszy cel implementacji)

1. Kalibracja 3 widoków (homografia).
2. Detekcja tipu + mapowanie na sektor.
3. Lokalny podgląd / log eventów JSON.
4. Praca najpierw na **nagraniach offline**, potem live kamery.

### Później

- Takeout / bounce-out / Robin Hood.
- Stabilność przy ciasnych grupach.
- Adapter → twentySix.
- Opcjonalny mały model tipów.

### Nierealistyczne jako gwarancja v1

- Accuracy jak Scolia (~99.5%+) od dnia 1.
- Zero kalibracji po przestawieniu sprzętu.
- Pełna odporność na wszystkie edge case’y.

## Realistyczne oczekiwania

Przy 3 kamerach + LED: **użyteczny prototyp / rekreacyjny scorер**, z możliwą ręczną korektą.  
Doganianie komercyjnych systemów = osobna, dłuższa faza jakości na realnych danych.

## Co użytkownik musi dostarczyć, żeby zacząć pracę

### Must-have

1. **Opis setupu**
   - modele kamer, rozdzielczość, FPS, USB/IP
   - jak zamontowane (kąty orientacyjne, stelaż)
   - LED: tak
   - model tarczy
   - OS komputera przy tarczy (Windows/Linux), zgrubnie CPU/RAM

2. **Dane z kamer (najważniejsze)** — osobno cam1/cam2/cam3, te same momenty:
   - pusta tarcza
   - 1 lotka w znanych miejscach (T20, D20, bull, T19, outside…)
   - wizyty 2–3 lotki (luźno)
   - ciasna grupa
   - takeout (wyciąganie)
   - bounce-out / pudło jeśli się uda  
   Format: video (mp4/mkv) lub sekwencje zdjęć.

3. **Ground truth** przy klipach, np.:
   `wizyta 1: T20, S5, D16`

4. **Decyzja produktowa na start**
   - lokalny MVP scorер najpierw (integracja z 26 później) — **preferowane**
   - wynik per lotka (`T20`); coords `(x,y)` mile widziane od początku

### Nice-to-have

- stałe nazwy kamer (lewa / góra / prawa)
- możliwość dogrywania materiału po feedbacku
- info o kolorach tipów/barreli (kontrast)
- potwierdzenie, że OpenCV widzi kamery na tym PC

### Niepotrzebne na start

- własny model AI / GPU
- idealne azymuty 120°
- od razu pełna integracja z twentySix

## Kickoff implementacji (gdy będą dane)

1. Paczka: opis + nagrania + ground truth.
2. Projekt lokalny: kalibracja → tip → sektor → event JSON.
3. Iteracja na plikach użytkownika.
4. Potem live kamery.
5. Potem adapter do twentySix.

## Minimalna paczka startowa (wystarczy do dnia 1)

1. 3× pusta tarcza (cam1/2/3)
2. 5–10 wizyt z podanymi wynikami
3. Krótki opis: OS, kamery, „LED jest”
4. Cel: lokalny MVP (26 później)

## Powiązanie z produktem twentySix

- Autoscórer = osobny lokalny komponent / ewentualnie osobne repo lub `tools/autoscorer`.
- twentySix nadal: lobby, FFA, turnieje, mobile, ręczne/tablet scoring.
- Kamerkowy scoring = kolejny **transport wejścia** wyników do istniejącego silnika gry — nie zastąpienie logiki gry.

## Otwarte (do potwierdzenia przy starcie implementacji)

- [ ] Nazwa projektu / lokalizacja w monorepo vs osobne repo
- [ ] Windows-first potwierdzone na docelowym PC
- [ ] Czy coords `(x,y)` wymagane w v1 eventach, czy wystarczy segment
- [ ] Termin / priorytet względem innych prac w 26
