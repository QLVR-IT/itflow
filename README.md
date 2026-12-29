# ITFlow in het Nederlands

Deze fork volgt [itflow-org/itflow](https://github.com/itflow-org/itflow) en zet Nederlandse teksten in de e-mails, het
klantportaal, de gastpagina's (facturen, offertes en beveiligde links) en de factuur-pdf's. De schermen voor medewerkers en
beheerders blijven Engels.

## Branches

| Branch | Wat erin staat |
| --- | --- |
| `vertaling` | De Nederlandse teksten, het vertaalscript en de tests. **Alleen hier werk je.** |
| `nl` | ITFlow met de teksten erin, automatisch gemaakt. Hier haalt de server zijn updates vandaan. Nooit met de hand wijzigen. |
| `master` | Kopie van ITFlow zelf. |

## Hoe een update binnenkomt

De workflow [Bijwerken](.github/workflows/bijwerken.yml) kijkt elke nacht of ITFlow een nieuwe versie heeft. Zo niet, dan stopt hij
meteen. Bij een nieuwe versie, en na elke wijziging op `vertaling`, doet hij het volgende:

1. De nieuwste ITFlow ophalen en de teksten erin zetten.
2. Alles testen in een tijdelijke installatie.
3. Alleen als alle tests slagen: het resultaat op `nl` zetten. Daarna ziet ITFlow het als gewone update.

- **Nieuwe Engelse teksten** houden een update niet tegen. Ze blijven Engels en staan in het issue "Nieuwe teksten om te vertalen".
- **Een mislukte test** houdt de update wel tegen. De server blijft dan op de vorige versie en GitHub stuurt een mail.

## Een tekst aanpassen

De teksten staan in [`nl/texts/`](nl/texts), één per regel: `English ¦ Nederlands`. Wijzig de rechterkant en sla op. Na de tests
staat de tekst op `nl`.

- `{1}`, `{2}` en HTML-tags moeten blijven staan. Ontbreekt er een, dan blijft de tekst Engels.
- Onder `## bestand` geldt een tekst alleen in dat bestand, onder `## bestand @functie` alleen in die functie.
- Wat in ITFlow zelf bij *Edit Wording* is opgeslagen, gaat voor op de tekst hier.

## Wat bewust Engels blijft

- **De vaste tekst in een contract.** ITFlow vergelijkt een verstuurd of ondertekend contract letterlijk met de tekst die het zelf
  maakt. Een vertaling zou lopende ondertekeningen intrekken. De schermen en mails eromheen zijn wel Nederlands.
- `##- Please type your reply above this line -##` in mails. Daaraan herkent ITFlow waar een antwoord begint.
- Namen die in de database staan, zoals ticketstatussen. Die wijzig je in ITFlow zelf.
- Logregels, ook die in het portaal onder Activiteit.

## Zelf bouwen en testen

Alleen Docker is nodig:

```bash
git clone --depth 1 https://github.com/itflow-org/itflow /tmp/itflow
tools/build.sh /tmp/itflow /tmp/out
tests/run.sh /tmp/out/en /tmp/out/nl
```

ITFlow en deze fork vallen onder de [AGPL-3.0](LICENSE).
