# Werken aan de vertaling

Lees eerst [README.md](README.md). Werk op een aparte branch en maak een pull request naar `vertaling`. Wijzig `nl` en `master` nooit
met de hand. Samenvoegen doet de ontwikkelaar.

## Nieuwe teksten vertalen (het issue "Nieuwe teksten om te vertalen")

1. Bouw de nieuwste ITFlow (zie README) en bekijk `report.md`.
2. Zoek elke tekst op in ITFlow. Ziet een klant hem? Vertaal hem in `nl/texts/`. Is het een logregel, databasewaarde of schermtekst
   voor medewerkers? Zet hem in `nl/ignore.json`.
3. "Codestukken die niet meer passen" horen bij `nl/code.json`: zoek de nieuwe code op en pas `from` en `to` aan.
4. Draai de tests.

## Schrijfstijl

Formeel ("u"), kort en gewoon Nederlands. Datums als `d-m-Y`, tijden als `H:i`. Gebruik dezelfde woorden als de bestaande teksten.

## Hoe het script kiest

`tools/translate.php` gebruikt de tokenizer van PHP en verandert alleen tekst.

- **Losse woorden** in code ("Open", "Paid", "Client") zijn vaak ook waarden in de database of een vergelijking. Die worden alleen
  vertaald als ze onder `## bestand` staan. Controleer dan elke plek in dat bestand; beperk het zo nodig met `@functie`.
- `nl/code.json`: exacte codestukken, voor wat met een tekst alleen niet kan (meervouden, JavaScript). Stukken met dezelfde `group`
  worden samen toegepast of geen van alle.
- `nl/keep.json`: functies die letterlijk gelijk moeten blijven (het contractdocument).
- `nl/dates.json`: datumnotaties. `nl/scope.json`: welke bestanden meedoen.
- Wordt een vertaalde tekst ergens in de code vergeleken, vertaal dan ook die vergelijking in `nl/code.json`. `tests/compared.php`
  bewaakt dit voor teksten van twee woorden of meer.

## Regels

- Geen geheimen, klantnamen of klantgegevens in deze repository: hij is openbaar.
- Code, commentaar en uitvoer van scripts in het Engels; README, issues, pull requests en commits in het Nederlands.
- Zet acties vast op een commit-SHA met de versie als commentaar.
