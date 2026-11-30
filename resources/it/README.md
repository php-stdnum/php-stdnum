# Italian reference data

The data behind the Belfiore (codice catastale) table, `belfiore.php`, which
`bin/generate-belfiore.php` builds from the three snapshots below. Each file's licence is
also recorded in `REUSE.toml`; `NOTICE.md` has the attributions.

| File | Content | Source | Licence |
|---|---|---|---|
| `belfiore.comuni.tsv` | catastale code and name of every Italian municipality, current and abolished | Agenzia delle Entrate, *Tabella dei codici catastali dei comuni* (T4), <https://www1.agenziaentrate.gov.it/servizi/codici/ricerca/VisualizzaTabella.php?ArcName=00T4> | open data by law, `LicenseRef-AdE-T4` (below) |
| `belfiore.esteri.tsv` | catastale (`Z`) code of every foreign state | ISTAT, *Codici delle unità territoriali estere*, <https://www.istat.it/it/archivio/6747> | CC-BY-4.0 (ISTAT's legal notice) |
| `belfiore.esteri-historical.tsv` | a few pre-1990 ceased foreign states no current official source covers | reducktion/socrates (`ItalyRegionsList`) | MIT |
| `belfiore.php` | the generated table | the three files above | MIT AND CC-BY-4.0 AND LicenseRef-AdE-T4 |

## Why the Agenzia delle Entrate table may be redistributed

The Agenzia publishes the T4 table without a licence. Under the Codice
dell'Amministrazione Digitale (D.Lgs. 82/2005), art. 52, comma 2, data that a body under
art. 2, comma 2, publishes without expressly adopting a licence «si intendono rilasciati
come dati di tipo aperto», except where the publication concerns personal data; art. 1,
comma 1, lett. l-ter) defines open data as data usable «da parte di chiunque, anche per
finalità commerciali». The Agenzia is such a body: art. 2, comma 2, lett. a) covers the
public administrations of D.Lgs. 165/2001, art. 1, comma 2, which include «le Agenzie di
cui al decreto legislativo 30 luglio 1999, n. 300», and art. 57, comma 1, of that decree
establishes «l'agenzia delle entrate». The table holds municipality codes and names only,
no personal data. The full texts and links are in `LICENSES/LicenseRef-AdE-T4.txt`.

## The tables as databases, and the texts quoted

Each snapshot copies a whole table, so the EU database right (Directive 96/9/EC; in Italy,
L. 633/1941 art. 102-bis) is covered as well as copyright: CC BY 4.0, under which ISTAT
publishes, licenses the database right in its section 4 («the right to extract, reuse,
reproduce, and Share all or a substantial portion of the contents of the database»), with
attribution (`NOTICE.md`); the Agenzia's table is open data by law, and the definition it falls
under is data usable by anyone, commercially too, «in formato disaggregato». The historical rows
are a few dozen entries of reducktion/socrates, used under its MIT licence. The article texts in
`LICENSES/LicenseRef-AdE-T4.txt` are official texts of the Italian State, outside copyright:
L. 633/1941, art. 5, «Le disposizioni di questa legge non si applicano ai testi degli atti
ufficiali dello stato e delle Amministrazioni pubbliche, sia italiane che straniere.» Each basis
was re-read at its source on 2026-10-27.
