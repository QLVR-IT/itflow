# ITFlow in het Nederlands

Openbare fork van [itflow-org/itflow](https://github.com/itflow-org/itflow) die Nederlandse teksten in de mails, het klantportaal, de
gastpagina's en de pdf's zet. Communiceer, commit en documenteer in het Nederlands.

Zie [README.md](README.md) voor de branches, hoe een update binnenkomt, hoe een tekstregel eruitziet en wat bewust Engels blijft.

## Structuur

- `nl/texts/`: de vertalingen, `English ¦ Nederlands`. `words.txt` bevat de losse woorden, per bestand.
- `nl/code.json`: exacte codestukken, voor wat met een tekst alleen niet kan (meervouden, JavaScript, vergelijkingen).
- `nl/scope.json`: welke bestanden meedoen. `nl/dates.json`: datumnotaties.
- `nl/keep.json`: functies die letterlijk gelijk moeten blijven. `nl/ignore.json`: teksten die Engels mogen blijven.
- `tools/translate.php`: zet de teksten erin. `tools/build.sh`: bouwt. `tools/publish.sh`: maakt de commit voor `nl`.
- `tests/run.sh`: alle tests, in tijdelijke containers zonder internet.
- `.github/workflows/bijwerken.yml`: controleert, bouwt, test en publiceert.

## Vaste keuzes

- Zo min mogelijk code van ITFlow wijzigen. Kan het met een regel in `nl/texts/`, gebruik dan geen `nl/code.json`.
- Het script werkt met de tokenizer van PHP en verandert alleen tekst. Zonder teksten mag het geen byte wijzigen; `build.sh`
  controleert dat.
- Een ontbrekende vertaling houdt een update nooit tegen, een mislukte test altijd. Maak een test niet soepeler om een update door te
  laten.
- Alleen bouwen als ITFlow een nieuwe versie heeft of de vertaling is gewijzigd, niet elke nacht.
- `nl` krijgt alleen nieuwe commits bovenop de oude, want de server haalt hier zijn updates vandaan. Nooit force-pushen.
- Code van ITFlow draait in de workflow nooit met schrijfrechten. Houd `testen` en `publiceren` dus gescheiden.
- De tekst van het contractdocument blijft Engels en letterlijk gelijk. Anders trekt ITFlow lopende ondertekeningen in.
- `##- Please type your reply above this line -##` blijft Engels. Daaraan herkent ITFlow een antwoord.
- De schermen voor medewerkers en beheerders blijven voorlopig Engels, tot een paar updates goed zijn gegaan. Begin daar niet aan
  zonder overleg.
- Facturatie blijft vertaald en getest, ook al gebruikt niet iedereen dat deel.
- Zet acties vast op een commit-SHA, met de versie erachter als commentaar.

## Schrijfstijl van de vertaling

- Formeel ("u"), kort en gewoon Nederlands. Datums als `d-m-Y`, tijden als `H:i`.
- Zoek eerst in `nl/texts/` hoe een woord al is vertaald en gebruik hetzelfde woord.
- Lees een zin met `{1}` met een echte waarde erin. Zo voorkom je fouten als "heeft heeft".

## Nieuwe teksten vertalen

Ze staan in het issue "Nieuwe teksten om te vertalen". De workflow werkt dat bij en sluit het als alles is vertaald.

1. Bouw de nieuwste ITFlow en bekijk `report.md` in de uitvoermap.
2. Zoek elke tekst op in ITFlow. Ziet een klant hem? Vertaal hem in `nl/texts/`. Is het een logregel, databasewaarde of schermtekst
   voor medewerkers? Zet hem in `nl/ignore.json`.
3. "Codestukken die niet meer passen" horen bij `nl/code.json`. Zoek de nieuwe code op en pas `from` en `to` aan.
4. Draai de tests.

## Valkuilen

- **Losse woorden** ("Open", "Paid", "Client") zijn vaak ook databasewaarden. Ze worden alleen vertaald onder `## bestand`. Controleer
  elke plek in dat bestand en beperk het zo nodig met `@functie`.
- **Vergelijkingen:** soms kijkt ITFlow in de code naar een tekst die het ook toont, zoals "Payment reminder". Vertaal dan ook de
  vergelijking, in `nl/code.json`. `tests/compared.php` bewaakt dit alleen voor teksten van twee woorden of meer.
- **Codestukken die bij elkaar horen** krijgen dezelfde `group`. Dan worden ze allemaal toegepast of geen van alle.
- **`gh` in een fork** kan de repository van ITFlow zelf kiezen. Geef daarom altijd `-R QLVR-IT/itflow` mee.

## Bouwen en testen

Alleen Docker is nodig. Kies een lege uitvoermap: `build.sh` vervangt daarin `en`, `nl` en `plain`.

```bash
git clone --depth 1 https://github.com/itflow-org/itflow /tmp/itflow
tools/build.sh /tmp/itflow /tmp/out
tests/run.sh /tmp/out/en /tmp/out/nl
```

- Met `KEEP=/tmp/paginas` voor `tests/run.sh` bewaar je de uitvoer van de portaaltest, om na te kijken.
- Bekijk gewijzigde pagina's en pdf's ook zelf. De tests zien of iets werkt, niet of het goed leest of past.
- Niet getest: online betalen via Stripe en het echt versturen van mail. Meld dat als een wijziging daaraan raakt.

## Werkwijze

1. Maak een branch vanaf `vertaling`, bijvoorbeeld `issue-12-onderwerp` als er een issue is. Wijzig `nl` en `master` nooit met de hand.
2. Bouw en test zoals hierboven. Werk de README en dit bestand bij als er iets verandert aan wat daar staat.
3. Maak een pull request naar `vertaling`, met `Closes #12` als er een issue is.
4. De ontwikkelaar beoordeelt en voegt samen. **Samenvoegen is publiceren:** slagen de tests, dan staat het resultaat meteen op `nl`
   en kan de server het ophalen.
5. Voeg niet samen bij een rood kruis. GitHub houdt dat niet zelf tegen, want `vertaling` is niet beveiligd.
6. Ruim de branch na het samenvoegen op, lokaal en op GitHub. Controleer eerst dat alle commits in `vertaling` zitten. Andere branches
   alleen na overleg.

De server bijwerken of omzetten doet de ontwikkelaar zelf.

## GitHub

Claude Code werkt onder het account van de ontwikkelaar, niet via een bot. Alles is openbaar en staat op diens naam, dus schrijf
zorgvuldig.

- Pull requests openen in deze fork mag zonder vooraf te vragen. Issues, pull requests en reacties bij `itflow-org/itflow` alleen als
  de ontwikkelaar daar expliciet om vraagt.
- Push niet naar `vertaling`. Voeg alleen samen als de ontwikkelaar daar expliciet om vraagt, nooit automatisch.
- Stem destructieve stappen eerst af, zoals force-push, branches of data verwijderen en geschiedenis herschrijven.
- Geen verwijzingen naar Claude of andere AI-tools in commits en in de tekst van pull requests en issues. Dus ook geen
  `Co-Authored-By` of `Generated with`. Enige uitzondering is de aanhef van reacties.
- Reacties in issues en pull requests plaatsen mag zonder vooraf te vragen, voor bevindingen, voortgang, besluiten en vragen. Lees
  eerst de bestaande reacties en begin altijd met `🤖 **Claude:**`.
- Issues sluiten gaat via een samengevoegde pull request, door de workflow of door de ontwikkelaar.

## Openbare repository

Zet nergens wachtwoorden, geheimen, klantnamen, klantgegevens, privéadressen, mailinhoud of details van de eigen server in. Dat geldt
ook voor testgegevens, schermafbeeldingen, commits, issues en reacties. Gebruik `example.com` en verzonnen namen, en commit met het
`noreply`-adres van GitHub.

## Taal

- **Engels:** code, namen van bestanden, functies en variabelen, commentaar in code en uitvoer van scripts.
- **Nederlands:** alles wat mensen op GitHub lezen, zoals README, dit bestand, issues, pull requests, reacties, commits en de namen en
  meldingen in de workflow.

## Dit bestand bijhouden

- Geeft de ontwikkelaar een instructie over de werkwijze of een vaste keuze, voeg die dan hier toe.
- Vraag het eerst bij twijfel, een mogelijke dubbeling of een tegenstrijdigheid met een bestaande afspraak.
