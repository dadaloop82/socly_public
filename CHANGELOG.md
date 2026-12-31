# Changelog

All notable changes to the public Socly base product are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and versions follow the automatic `1.<series>.<patch>` scheme: every commit on `main` bumps the patch,
every 100 patches bump the series, and each bump is published to this rep come ository by the release sync.


## [Unreleased]

### Added

- **Ricerca dentro il contenuto dei documenti**: la ricerca di «Verbali e Documenti» guarda anche dentro
  i file e non più solo titolo e note. Il testo di ogni PDF archiviato viene letto in sottofondo (la
  scelta del documento nel frattempo non cambia), con riconoscimento del testo (OCR) per le scansioni:
  si trova un documento cercando una parola che compare solo dentro il PDF, per esempio il nome di una
  controparte in un verbale o in un estratto conto. La lettura avviene da sola, in background: i
  controlli periodici girano durante l'uso dell'app (`documents.text_index`, ogni quarto d'ora), e
  l'OCR delle scansioni ha una voce di cron di sistema tutta sua (`bin/maintenance.php run-due`, ogni
  ora) che Socly installa da sé, alla fine dell'installazione o al primo controllo dell'istanza: se
  il server non lo permette, la riga da aggiungere a mano è in Impostazioni → Operazioni periodiche,
  insieme allo stato («Installato» / «Non installato») e al pulsante per installarla. In ogni caso
  nessuna operazione da lanciare a mano dopo l'aggiornamento, e gli archivi esistenti si indicizzano
  da soli. Nella pagina dell'archivio compaiono i documenti già letti e quelli in attesa, e la scheda
  di ogni documento mostra lo stato della lettura con l'anteprima del testo estratto.
- **Anteprima dei documenti dentro la pagina, con l'XML che si legge come fattura**: nell'add-on
  Fatture Agenzia delle Entrate il nome di ogni file caricato è il collegamento all'anteprima, che
  si apre in un popup dentro la pagina (non più in una scheda nuova) e si chiude con «Chiudi», con
  Esc o cliccando fuori. L'XML di una fattura elettronica non si vede più come testo: viene
  rappresentato come fattura secondo lo schema FatturaPA (cedente e cessionario, dati generali,
  righe, riepilogo IVA, pagamento, allegati) con il collegamento per scaricare il file originale.
  Lo stesso popup vale per i documenti delle fatture già archiviate.
- **Previsioni di spesa e di entrata nel preventivo**: ogni voce del preventivo può essere composta da
  ipotesi documentate (preventivo, contratto, storico, stima) con importo, periodo atteso, controparte
  e documento di supporto allegato. La voce può prendere l'importo dalle previsioni («Origine importo:
  da previsioni») e si aggiorna da sola; le previsioni **non sono movimenti di cassa**: non toccano il
  consuntivo, il Modello D né i totali di cassa. L'abbinamento con i movimenti che le chiudono è
  sempre confermato a mano: Socly propone i candidati (importo lordo, controparte, descrizione, data)
  sia dal preventivo sia dalla scheda del movimento, un movimento chiude una sola previsione e
  l'abbinamento si può sempre togliere. Le previsioni si inseriscono e si modificano sia sul preventivo
  in bozza sia su quello approvato: gli importi approvati delle voci restano congelati, la previsione
  aggiunge solo informazione. L'ingresso «Spese previste» è in alto nella pagina Prima cassa e apre il
  preventivo dell'anno direttamente sul pannello Previsioni. Il modulo di inserimento di una previsione
  ha lo stesso aspetto del nuovo movimento di cassa: le due schede Spesa/Entrata in alto e poi i
  riquadri di importo e data, previsione, controparte e documento.
- **Ricerca per controparte nel libro cassa**: il filtro «Controparte» è sempre visibile accanto alla
  ricerca generale e lavora sul testo libero del beneficiario o sul nome del socio collegato, parola
  per parola («rossi mario» trova «Mario Rossi»); il filtro esatto dentro «Filtri» resta per i
  drill-down di «Gestione Controparti».
- **Builder dei PDF: lingua e sezioni prima di generare**: ogni documento stampabile (rendiconto di
  preventivo, bilancio annuale, dichiarazione degli organi sociali, organigramma, libro soci, domanda di
  iscrizione, rendiconto Modello D) chiede prima la lingua del documento (italiano, tedesco, inglese) e
  quali sezioni e grafici includere: il PDF nasce già senza le parti non spuntate. Dopo «Genera PDF» si
  apre la stampa del browser; con `?pdf_build=1` si salta il builder (tutte le sezioni).
- **Rendiconto di preventivo su misura: colonne delle entrate e voci da stampare**: nel builder del PDF
  del piano finanziario si sceglie quali colonne stampare nelle righe di entrata (Preventivo,
  Consuntivo, Residuo — le uscite tengono tutte e tre) e si tolgono le voci che non servono, una per
  una; le voci escluse escono dal piano e dall'annesso dei documenti, i totali di sezione sommano solo
  quelle stampate.
- **Lingua e sezioni del verbale**: nel passo finale della creazione del verbale si sceglie la lingua
  del PDF e quali sezioni stampare (presenze e quorum, ordine del giorno ed esiti, note, chiusura,
  firme); il documento archiviato conserva la lingua scelta.
- **Importazione manuale delle fatture elettroniche nell'add-on Agenzia delle Entrate**: la pagina
  dell'add-on ha due schede, «Importazione dal sito AdE» (estensione Chrome) e «Importazione
  manuale». La scheda manuale è un wizard in quattro passaggi: carichi più file anche misti (XML
  FatturaPA, P7M, PDF delle fatture cartacee, con OCR quando il PDF è una scansione), Socly ti dice
  cosa ha letto in ogni file e cosa non torna (data o totale mancanti, direzione non riconosciuta,
  totale del PDF diverso da quello in archivio, stessa fattura o stesso movimento due volte nel
  lotto), poi ti mostra per ogni fattura il movimento di prima cassa proposto — quelli già abbinati
  sono segnati come «già assegnata» e restano intatti — e alla fine confermi: solo allora le fatture
  vengono archiviate, i documenti aggiunti e i movimenti selezionati aggiornati (numero, data,
  titolo, beneficiario e PDF allegato). Il PDF che è la copia cartacea di una fattura elettronica
  viene collegato alla fattura già presente invece di crearne una seconda.

### Changed

- **Pagina di offerta degli add-on: l'immagine sta in testata e i testi senza prezzo o senza link
  mandano su socly.it**: la figura dell'offerta non occupa più una colonna a sé ma la testata della
  pagina, per non più di un quarto della sua larghezza, e il testo resta il protagonista. Quando il
  catalogo non pubblica un prezzo la voce «Prezzo» dice «Visita socly.it per maggiori dettagli»
  invece di «Non disponibile all'acquisto», e senza pulsanti d'acquisto l'avviso invita a visitare
  socly.it o a scrivere a info@socly.it per informazioni e modalità d'acquisto.
- **Ogni documento si apre in un'anteprima ingrandibile, e sotto il file ci sono i collegamenti che
  lo usano**: nella scheda del movimento la «Pezza giustificativa» diventa una riga compatta
  (miniatura, nome, stato, bottoni a destra) e il clic sul documento — come sul nome del file nel
  libro mastro, nella scheda del movimento e in Verbali e Documenti — apre un popup dentro la
  pagina invece di una scheda nuova: le immagini si ingrandiscono con i bottoni −/100%/+ e con
  Ctrl/⌘ + rotellina, i PDF si leggono con il visualizzatore del browser, e c'è «Apri in una nuova
  scheda». Sotto ogni file compare in piccolo «Collegato a» con i movimenti, le previsioni, le
  votazioni o i forum che puntano allo stesso documento: ogni voce è un collegamento alla sua
  pagina. Il repository degli allegati resta uno solo — Verbali e Documenti: una migrazione collega
  al proprio archivio i documenti che non avevano ancora un collegamento.
- **Importazione manuale: l'anteprima si apre dalla lente in fondo alla riga, il movimento si sceglie
  a mano e la conferma dice fattura per fattura a quale movimento è abbinata**: nell'add-on Fatture
  Agenzia delle Entrate il nome del file non è più un collegamento di testo: accanto c'è una lente
  (anche nella tabella delle fatture archiviate) che apre lo stesso popup di anteprima. Nei sotto-passi
  «Proposti» e «Non trovati» di «Abbinamenti», e nelle righe «Da correggere», l'operatore sceglie il
  movimento con «Abbina» tra al massimo 6 movimenti entro ±15 giorni dalla data della fattura con
  controparte e importo uguali o simili (quelli già proposti a un'altra fattura del lotto sono segnati);
  la scelta diventa un abbinamento «Scelto a mano» e si annulla con «Annulla scelta». Quando il
  movimento compatibile è uno solo la fattura non è più «ambigua» ma una proposta come le altre — se
  la somiglianza è bassa lo dice l'avviso «somiglianza bassa» — e il movimento già proposto alla
  fattura ha sempre il suo «Abbina», anche quando cade fuori dai ±15 giorni (tranne quando l'importo è
  palesemente un altro: lì il picker lo segnala e al posto di «Abbina» c'è «Elimina abbinamento»). Se
  la fattura ha già un
  movimento il pulsante dice «Mostra il movimento» (non più «Abbina») e apre la fattura con il
  movimento abbinato in cima: data, importo, descrizione, beneficiario, numero fattura e «Annulla
  abbinamento». Il passo di
  conferma non è più un elenco di frasi: due tabelle con «Fatture e movimento scelto» (file, fattura,
  movimento, esito) e «Restano senza movimento», con i conteggi in testa (Fatture Agenzia delle
  Entrate 2.5.2).
- **Importazione manuale: gli abbinamenti in tre sotto-passi e senza caselle da spuntare**: il
  passo «Abbinamenti» mostra prima gli abbinamenti sicuri (e quelli da correggere, quando importo o
  data del movimento non tornano), poi gli abbinamenti proposti (più movimenti compatibili), infine
  le fatture senza movimento; alla conferma vengono applicati tutti gli abbinamenti proposti e le
  fatture «Già assegnata» restano come sono. I bottoni di ogni passo (indietro, avanti, conferma)
  stanno in cima al passo e non più in fondo (Fatture Agenzia delle Entrate 2.4.0).
- **Decreti dell'ente pubblico in una scheda propria, più di uno per anno**: il decreto non sta più
  dentro il bilancio preventivo (arriva dopo l'approvazione): i decreti hanno la scheda «Decreti»,
  subito dopo «Consuntivo», con un blocco per ogni anno, quanti decreti servono e per ciascuno la
  voce di preventivo a cui si riferisce. Nel confronto preventivo/consuntivo quella voce usa la cifra
  del decreto (contributo concesso per un'entrata, spesa ammessa per un'uscita) invece dell'estratto
  conto bancario, e la tabella lo segnala con «da decreto · cassa: …». I decreti già registrati
  vengono migrati nella nuova tabella.
- **Bottoni di testa con l'etichetta, non più la sola icona**: «Esporta PDF», «Scarica il modello»,
  «Scarica il report» e gli altri comandi in testa alle pagine dicono cosa fanno invece di mostrare
  un foglio o una freccia.

### Fixed

- **Elenco soci non si apriva più (pagina di errore)**: la pagina «Soci» rispondeva con «Si è verificato
  un problema tecnico interno», sia nell'edizione stand-alone sia nelle installazioni con database
  MySQL/MariaDB: la condizione che cerca i minorenni senza genitore collegato aveva una parentesi in più
  e il database rifiutava l'intera query. Ora l'elenco soci torna a caricarsi, con i suoi filtri per
  anomalia (dati obbligatori mancanti, pagamenti non allineati alla prima cassa, «qualsiasi anomalia») e
  il contatore del banner. Un controllo automatico di rilascio esegue davvero quelle query su SQLite:
  una parentesi sbagliata non può più passare inosservata.
- **Statistiche non si aprivano nell'edizione stand-alone**: la pagina «Statistiche» chiedeva al
  database la funzione `WEEKDAY`, che nell'edizione stand-alone (SQLite) non esisteva. Ora è fornita
  dallo strato di compatibilità, quindi giorno della settimana, stagioni e registrazioni si mostrano di
  nuovo anche nell'app desktop.
- **Previsioni del preventivo — salvataggio di nuovo possibile**: salvando una previsione di spesa o
  di entrata Socly rispondeva con la pagina di errore «Si è verificato un problema tecnico interno»
  (codice di riferimento da indicare all’assistenza): il modulo chiamava un metodo che esisteva solo
  nel preventivo e non nella gestione delle previsioni. Ora il salvataggio, la modifica,
  l’eliminazione, il cambio di stato e l’abbinamento con un movimento funzionano e registrano chi li
  ha fatti. Un controllo automatico di rilascio verifica che ogni metodo chiamato dai moduli esista
  davvero, così l’errore non può ripresentarsi in silenzio.
- **Abbinamento proposto a una fattura di importo completamente diverso: niente «Abbina», si elimina**:
  nell'add-on Fatture Agenzia delle Entrate una fattura da 2.000 € poteva ritrovarsi abbinata a un
  movimento da 87 € perché il numero della fattura combaciava solo in parte. Ora un numero parziale non
  basta più a giustificare un importo diverso (stessa soglia dell'avviso «importo diverso»): quel
  movimento non viene proposto né dalla ricerca automatica né dall'elenco manuale, e quando la proposta
  sbagliata è già in elenco il picker lo dice in rosso (data, importo del movimento e importo della
  fattura) e al posto di «Abbina» offre «Elimina abbinamento»: la fattura resta senza movimento, il
  movimento torna libero e alla conferma la fattura viene archiviata da sola. La proposta eliminata
  finisce tra quelle senza movimento con l'etichetta «Abbinamento eliminato» e si può riportare indietro
  con «Ripristina proposta» (Fatture Agenzia delle Entrate 2.6.0).
- **Il documento della fattura arriva sul movimento abbinato**: abbinando una fattura dell'Agenzia
  delle Entrate il movimento riceveva i campi (numero, data, titolo, beneficiario) ma non il
  documento: il PDF di una fattura elettronica è un file a sé e nell'importazione manuale arriva
  all'archivio qualche istante dopo l'abbinamento, quindi al momento del collegamento non c'era
  ancora nulla da allegare. Ora il documento viene messo sul movimento appena è disponibile — il PDF
  se c'è, altrimenti l'XML della fattura elettronica — e la scheda del movimento lo mostra: il
  documento è lo stesso file dell'archivio (non una copia) ed è collegato al movimento in «Verbali
  e documenti», con il numero del documento sul movimento. Vale per l'importazione manuale, per
  «Abbina» dalla scheda della fattura e per gli abbinamenti già fatti senza documento: un movimento
  che ha già un documento non viene toccato (Fatture Agenzia delle Entrate 2.5.3).
- **Add-on non acquistati: la pagina mostra sempre i testi aggiornati e nel menu sparisce «Acquista»**:
  la voce dell'add-on in vendita nel menu di sinistra non porta più l'etichetta «Acquista» (resta una
  voce come le altre); aprendola, la pagina d'offerta rilegge il catalogo da socly.it a ogni visita,
  quindi titolo, premessa, testo, immagine, prezzo e bottoni sono quelli pubblicati poco prima in
  admin, senza attendere l'ora di cache (e senza che una cache intermedia possa servirne una copia
  vecchia). Se il catalogo non si riesce a leggere o l'add-on non è ancora pubblicato, la pagina non
  risponde più 404: invita ad aprire socly.it per i dettagli e l'acquisto.
- **Nessun errore di caricamento dopo l'aggiornamento a 1.17.78**: il servizio delle previsioni del
  preventivo era stato pubblicato con qualche carattere spurio prima di `<?php`, quindi il file non
  si compilava e le pagine che lo usano (Bilanci e la scheda di un movimento) rispondevano «Si è
  verificato un problema tecnico interno a SOCLY · strict_types declaration must be the very first
  statement in the script». Il file ora si apre correttamente e il guard di aggiornamento controlla
  che tutti i file PHP di `app/`, `bootstrap/`, `public/`, `plugins/`, `bin/` e `tools/` inizino
  davvero con `<?php` (o con la riga `#!` negli script CLI), e che anche le viste di `resources/`
  inizino con `<?php` (restano escluse solo le tre viste che aprono direttamente con l'HTML).
- **Scheda utente: la pagina non va più in errore**: aprendo «Utenti → modifica» l'app si fermava su
  «Si è verificato un problema tecnico interno a SOCLY» (riferimento `Class
  "Socly\Controllers\PlatformMasterAccess" not found`). Mancava l'import della classe nel
  controller degli utenti; la lista utenti e il resto dell'app non erano toccati. Un controllo nuovo
  del guard di aggiornamento ora cerca in tutto `app/` le classi usate come `Nome::` senza il
  relativo `use`, così lo stesso errore non può ripresentarsi in silenzio.
- **Una fattura è una riga sola, anche se arriva in XML e PDF**: nell'importazione manuale il PDF e
  l'XML della stessa fattura (o la stessa fattura caricata due volte) sono raggruppati in una sola
  scheda con tutti i suoi documenti, che vengono archiviati sulla stessa fattura: non nascono più
  due fatture né due righe negli abbinamenti. Il raggruppamento confronta il numero normalizzato e
  la data, e unisce i file anche quando il PDF non riporta la data (Fatture Agenzia delle Entrate
  2.4.0).
- **Caricamento delle fatture: il caricamento a mano non si ferma più al secondo documento**: con
  una selezione grande (centinaia di PDF) la lettura si interrompeva con «Connessione interrotta
  durante la lettura: ricarica i file.» e andava ricominciata da capo. La causa era il confronto con
  i movimenti di prima cassa: il numero di fattura normalizzato finiva in numeri interi e il
  confronto andava in errore fatale appena un movimento scritto a mano (senza numero di fattura)
  veniva valutato (add-on Fatture Agenzia delle Entrate 2.3.4). Ora i numeri restano testo, un
  documento illeggibile resta nell'elenco con l'errore generico senza fermare gli altri e un
  confronto che fallisce lascia la fattura «senza proposta» invece di interrompere il caricamento.
- **La versione dell'add-on nel menù laterale corrisponde a quella installata**: la voce di menù
  di un add-on (Fatture Agenzia delle Entrate, Votazioni del direttivo, Forum interno) stampava la
  versione scritta a mano in `plugin.php`, rimasta indietro rispetto al pacchetto: dopo
  l'aggiornamento alla 2.3.2 il menù diceva ancora 2.2.0 mentre la pagina Add-on elencava 2.3.2.
  Ora la versione arriva da `addon.json` del pacchetto installato, e il controllo
  `tools/checks/addons-guard.php` verifica che i due numeri coincidano.
- **Quota volontari: il tetto di cassa segue i due bottoni del decreto**: con «Quota volontari
  inclusa» il **Tetto di cassa** è la spesa ammessa **meno** la quota volontari (quanto resta da
  coprire con denaro reale), con «Quota volontari esclusa» il tetto è la spesa ammessa intera. I due
  casi erano scambiati: la quota inclusa mostrava la spesa ammessa intera e la quota esclusa scendeva
  alla differenza. Di conseguenza anche lo scostamento dice «su … (ammessa − quota volontari)»
  quando la quota è inclusa e «su … (spesa ammessa)» quando è esclusa, e la riga «quota volontari …
  non passano dalla cassa» compare solo con la quota inclusa.
- **Scadenze nella barra laterale — niente più elenco intero a ogni ricarica**: la pagina arrivava
  con tutte le scadenze in arrivo (fino a dodici righe) e solo dopo il caricamento dello script
  restava la prima con il collegamento «+N altre»; nell'attesa la barra laterale si riempiva di
  tutte le scadenze e poi si richiudeva di colpo. Ora la pagina nasce già ridotta alla scadenza più
  vicina (o già scaduta) con «+N altre» sotto: lo script continua a farle ruotare e a espandere
  l'elenco, ma non c'è più nessuno scatto al ricaricamento.
- **La lingua scelta per un PDF non cambia più quella dell'interfaccia**: nel builder dei documenti
  la lingua del foglio viaggiava come `lang=` sulla stessa URL della pagina e il middleware della
  lingua la scambiava per il cambio di lingua dell'interfaccia, tenendola in sessione: dopo un
  rendiconto generato in tedesco l'app restava in tedesco anche con «Lingua predefinita» su
  italiano, finché non si svuotava la sessione. Ora il builder manda `pdf_lang`: la lingua del
  documento vale solo per quella stampa e l'interfaccia resta quella dell'utente (i vecchi link con
  `?pdf_build=1&lang=…` funzionano ancora e non toccano più la sessione).
- **Wizard di configurazione — il browser non chiede più «Vuoi uscire dal sito?» a ogni passaggio**:
  il modulo del wizard porta la protezione «modifiche non salvate» delle form dell’app, ma il
  wizard salva il passaggio con un invio programmatico (dopo aver annullato l’evento di invio):
  la protezione non vedeva l’invio, alzava l’avviso nativo del browser e, se si rispondeva
  «Annulla», la pagina restava bloccata sull’attesa e bisognava ricaricare. Ora ogni invio del
  wizard (passaggio successivo, «Compila più tardi» che rimanda il passaggio, uscita e annullamento)
  viene marcato `data-leaving` su tutti i moduli del wizard e non fa scattare l’avviso: il
  passaggio va avanti da solo, e la protezione resta attiva per indietro/chiusura della scheda
  (si riattiva anche quando il browser ripristina la pagina dalla cache).
- **Edizione desktop — installazione Linux di nuovo utilizzabile**: da 1.17.29 il runtime Linux
  veniva dalla build static-php-cli `bulk`, che porta Swoole al posto di `pdo_sqlite`: manca
  `PDO::sqliteCreateFunction()`, le funzioni MySQL emulate sulla connessione SQLite non si
  registravano e **ogni pagina rispondeva 500**. Ora i target Unix usano la build `common`
  (SQLite completo, curl, gd, zip, openssl, mbstring), il controllo di avvio segnala un runtime
  senza `PDO::sqliteCreateFunction()` invece di avviare un’app rotta, e il build verifica il
  binario scaricato (SQLite, `sqliteCreateFunction`, supporto Ed25519) prima di impacchettarlo: una
  build inadatta fallisce lì, non in mano all’utente.
- **Voci «Acquista» degli add-on anche senza estensione `sodium`**: il catalogo firmato (Ed25519)
  non veniva verificato nei runtime senza `sodium` (build desktop `common` e Windows `spc-max`),
  quindi nella barra laterale non comparivano le voci degli add-on da comprare. Ora la verifica
  passa dal polyfill `paragonie/sodium_compat` (dipendenza del progetto, inclusa in `vendor/`):
  stesse funzioni, stesso esito, firma mancante o sbagliata sempre rifiutata.
- **Reset della configurazione associativa — nessun errore più nel log**: la pulizia cancellava
  anche da una tabella `association_officers` che la migrazione 005 ha sostituito con
  `association_roles`/`association_people` (già svuotate a parte), lasciando un ERROR
  `db.query_failed` in `app.log` a ogni reset.
- **Backup automatico — messaggio corretto**: il launcher salta il backup se ne esiste già uno
  nelle ultime 24 ore, ma scriveva «Today’s backup is already saved» anche quando il backup in
  cartella era di ieri; ora dice «A backup from the last day is already saved» con il nome del file.
- **«Dati del decreto» — modulo in ordine**: nel preventivo i due moduli del decreto stavano su
  griglie diverse (il primo su quattro colonne che si allargavano a riempire, il secondo su tre),
  così «Quota volontari (%)» e «Base di calcolo» non cadevano sotto «Spesa ammessa» e «Contributo
  concesso», e i campi senza suggerimento (protocollo, data) si allungavano in altezza fino a
  pareggiare quelli con il suggerimento. Ora i due moduli usano le stesse quattro colonne (due
  sotto i 960 px, una sotto i 560 px), gli input hanno tutti la stessa altezza e la spunta «Calcola
  la quota coperta da volontariato» occupa le prime due colonne, sulla stessa riga degli input di
  quota e base di calcolo, in una scheda più compatta.
- **Movimenti :year fuori dal preventivo — segni e colori**: la colonna **Effettivo** stampava
  gli importi senza segno e tutti dello stesso colore, così entrate e uscite fuori dal preventivo
  si assomigliavano. Ora l’**entrata** porta il «+» in **verde** e l’**uscita** il «−» in **rosso**
  (gli stessi colori del giornale di cassa): si vede a colpo d’occhio quanto è entrato e quanto è
  uscito, e i totali con segno tornano con le entrate/uscite fuori dal progetto.
- **Schede dei preventivi nell’elenco (Preventivo)**: le schede dell’anno sono affiancate ma di
  altezza diversa — quella dell’anno in corso non ha il blocco del decreto — e gli elementi si
  sparpagliavano: le cifre scendevano e i pulsanti in basso si allungavano a tutta la riga. Ora il
  contenuto resta in alto, i pulsanti sono allineati sul bordo inferiore di tutte le schede e hanno
  la stessa altezza; l’etichetta dell’anno e il titolo non spingono più i distintivi («Anno in
  corso», «Approvato») uno sopra l’altro, e la matita non si sovrappone più al distintivo.
- **«Riferito all’anno precedente» senza anno precedente**: la casella si può spuntare anche quando
  l’anno prima non ha un preventivo (es. un movimento 2025 e nessun preventivo 2024). Il movimento
  resta senza centro di costo e in **Movimenti :year fuori dal preventivo** compare col motivo
  «Riferito all’anno precedente» — non più «Escluso dal preventivo per scelta» né «Nessuna voce in
  preventivo» — e non conta come voce mancante. Il motivo porta al registro filtrato
  (`budget_item_id=__prev_year__`); il filtro «Riferito all’anno precedente» è anche nell’elenco
  movimenti.
- **Nessuna assegnazione automatica del centro di costo / progetto**: un movimento senza progetto
  non viene più agganciato da solo a una voce del preventivo in base alla categoria — né salvando,
  né modificando in blocco, né aprendo **Preventivo vs consuntivo**, né scegliendo la categoria nel
  modulo. Resta fuori dai capitoli e compare in **Movimenti :year fuori dal preventivo** con il
  motivo corrispondente («Nessun centro di costo assegnato», «Più voci con la stessa categoria»,
  «Nessuna voce in preventivo» oppure «Escluso dal preventivo per scelta»); il centro di costo lo
  assegna solo chi compila il movimento.
- **Movimenti tolti dal preventivo** (centro di costo / progetto): togliendo il centro di
  costo/progetto da un movimento — «Nessun progetto specifico — gestione ordinaria» — il movimento
  usciva dai capitoli del preventivo ma spariva anche da **Movimenti :year fuori dal preventivo**,
  e la cassa dell’anno non tornava più con i capitoli. Ora è elencato lì con il motivo «Escluso dal
  preventivo per scelta», resta fuori dai capitoli (nessuna reimputazione automatica per categoria)
  e non conta come «voce mancante»: il consuntivo sommato ai movimenti fuori dal preventivo torna
  con la prima cassa dell’anno.
- **Ricerca movimenti per nome del socio**: scrivendo **nome e cognome** («Elena Conti», «Conti
  Elena», con o senza virgola) il movimento non veniva trovato, perché nome e cognome stanno in due
  campi separati e la ricerca confrontava l’intera frase con un solo campo. Ora ogni parola digitata
  deve corrispondere al nome o al cognome dello stesso socio, in qualsiasi ordine: nome e cognome
  insieme trovano i movimenti del socio, il solo cognome continua a funzionare come prima.
- **Modello D (RUNTS) e ritenute d’acconto**: una fattura con ritenuta veniva contata due volte —
  l’uscita al netto del pagamento e, in più, il versamento F24 della ritenuta letto come seconda
  uscita. Ora il rendiconto legge i costi **al lordo della ritenuta** e salta le righe F24, quindi
  la fattura pesa una volta sola (per intero) e l’F24 non aggiunge nulla; Prima cassa, saldi e
  apertura dei conti continuano a leggere il denaro realmente uscito (F24 compreso), così il conto
  resta in pareggio.
- **Fatture Agenzia delle Entrate** (`agenzia_entrate_invoices` 2.0.7): la ricerca libera
  dell'elenco fatture e la ricerca dei movimenti da abbinare andavano in errore su MariaDB
  («Invalid parameter number»), perché lo stesso segnaposto era usato per più colonne; ora ogni
  colonna ha il proprio.
- **Riconciliazione ordini Amazon** (add-on 1.3.3): stessa causa nella ricerca per articolo/ASIN
  della Panoramica ordini — la query sugli articoli usava un solo segnaposto per titolo e ASIN e
  veniva rifiutata, quindi gli ordini trovati per articolo restavano fuori dal filtro.
- **Edizione desktop — avvio con Socly già aperto**: avviando Socly mentre un’istanza è già aperta,
  il launcher chiude quella precedente (prima il server, poi la finestra, che si chiude senza
  errori) e ripete **tutti** i controlli come a un primo avvio: ricerca degli aggiornamenti,
  controlli di avvio, cartella dati, add-on, copia di sicurezza del database, server e apertura del
  browser. Prima si limitava ad aprire il browser sulla finestra già in esecuzione, senza rifare
  nessun controllo.

### Changed

- **Quota volontari inclusa / esclusa — due bottoni**: nel riquadro del decreto (confronto
  preventivo/consuntivo) l’etichetta e il pulsante «Escludi quota volontari» diventano **due
  bottoni uguali**: quello **attivo è verde pieno** e mostra la lettura in corso, l’altro è il
  bottone che la cambia. **«Quota volontari inclusa»** vuol dire quota **dentro** il calcolo: il tetto
  di cassa scende a quanto resta da coprire con denaro reale (es. 45.187,50 € = spesa ammessa −
  quota). **«Quota volontari esclusa»** vuol dire quota **fuori** dal calcolo: il tetto di cassa è la
  spesa ammessa intera (es. 60.250,00 €).
- **«Prestito infruttifero ricevuto da socio»**: la categoria dei movimenti di cassa (gruppo
  «Rapporti finanziari con i soci») non si chiama più «Finanziamento infruttifero ricevuto da
  socio»: è un **prestito** del socio all’associazione da restituire, non un contributo. Stessa
  dicitura in inglese («Interest-free loan received from a member») e in tedesco («Zinsloses
  Darlehen von einem Mitglied erhalten»).
- **Preventivo vs consuntivo — decreto dell’ente**: lo **Scostamento** ora ha il segno giusto —
  **negativo** quando l’anno ha speso oltre il tetto (prima usciva `+25.610,82 €` anche se erano
  soldi spesi in più) e positivo solo quando mancano spese documentate per arrivare al tetto. Il
  box del decreto dice a chiare lettere se la **quota volontari** è **inclusa** o **esclusa** e
  mostra il **Tetto di cassa** in grande: quanto resta da coprire in cassa (es. 45.187,50 € = ammessa
  − quota) con la quota **inclusa** nel calcolo, la spesa ammessa intera (es. 60.250,00 €) con la
  quota **esclusa** — con la **quota volontari** in piccolo sotto (es. 25% = 15.062,50 €). Il
  **Consuntivo prima cassa** dichiara di essere «tutte le uscite dell’anno, anche fuori dal
  progetto»: è il motivo per cui lo scostamento può essere molto ampio. Tolto il box **Fabbisogno
  residuo** dalla testata della pagina.
- **Colonne di «Movimenti :year fuori dal preventivo»**: la tabella ora si divide lo spazio fra le
  cinque colonne — **Tipologia** non si prende più tutto il resto della riga e **Direzione**,
  **Motivo**, **Movimenti** ed **Effettivo** non vengono più schiacciate a una parola per riga.
- **«Ritenute fiscali» al posto di «F24 e ritenute»**: la sezione si chiama ora **Ritenute fiscali**
  e non riguarda più solo la ritenuta d’acconto del 20%. Ogni ritenuta ha un **tipo** — ritenuta
  d’acconto 20% (prestazioni occasionali e autonomi), IRPEF e addizionali (dipendenti e co.co.co.),
  contributi INPS/INAIL, ritenuta su premi e vincite, altra ritenuta — scelto nel movimento e
  proposto con l’aliquota abituale (20% o 4%). La pagina mostra i totali dell’esercizio, il peso di
  ogni tipo con quanto resta da versare, i versamenti da fare raggruppati per scadenza con il
  conto alla rovescia («tra 5 giorni», «scaduta da 3 giorni»), gli F24 già collegati e le
  **scadenze fiscali dell’anno** (Certificazione Unica 16 marzo, deposito bilancio RUNTS 30 giugno,
  Modello Redditi ENC 30 settembre, Modello 770 31 ottobre, con l’indicazione di quali ti
  riguardano in base alle ritenute dell’anno prima), più un riepilogo delle altre imposte dell’APS
  (IRES, IRAP, IVA, bolli/registro/IMU/TARI/SIAE).
- **Scadenza F24 più precisa**: il versamento è dovuto il 16 del mese successivo al pagamento, ma
  ad agosto si va al 20 e se il 16 cade di sabato o domenica si slitta al lunedì successivo.

### Added

- **Finestra del launcher desktop in inglese, con il grande marchio SOCLY**: la finestra del
  terminale dell’edizione stand-alone (Windows e Linux, identica) apre con il grande **SOCLY**, la
  versione del programma desktop, il sito `https://socly.it` e il repository; sotto, una riga per
  ogni controllo con parole semplici («Aggiornamenti», «Database», «Connessione», «Risultato»),
  senza versioni di PHP, porte, percorsi o nomi di file. I dettagli tecnici non si perdono: viaggiano
  nella segnalazione.
- **Segnalazione degli errori al team Socly**: se Socly non parte (controllo fallito, cartella dati
  non scrivibile, server web che non risponde) la finestra dice cosa fare e invia da sola il report
  a socly.it, lo stesso canale dei crash dell’app; l’esito («segnalazione inviata») è stampato in
  finestra. Si spegne con `--no-report` o `SOCLY_DESKTOP_REPORT=0`.
- **Aggiornamento anche del launcher, non solo dell’app**: il wrapper (`socly.sh`, `socly.bat`,
  `Socly.app`) passa da `desktop/boot.php`, che avvia il launcher della versione installata
  dall’aggiornamento automatico: da quel momento l’aggiornamento OTA sostituisce anche il
  programma desktop. La console Windows commuta in UTF-8 così il marchio è identico a Linux.
- **Aggiornamento degli add-on all’avvio**: se l’installazione è configurata, prima di avviare il
  server il launcher esegue `desktop/addons.php` e installa/aggiorna i pacchetti concessi dalla
  licenza (stesso motore della pagina Add-on); senza licenza risponde «Nessun add-on installato».

### Changed

- **Prima configurazione dell’edizione desktop**: all’avvio di un’installazione senza
  configurazione si apre direttamente il wizard (`/setup`), non più la pagina di accesso con il
  pulsante «Riprendi la configurazione». Le installazioni ospitate mantengono la pagina di accesso
  come unica porta.

### Fixed

- **Aggiornamento all’avvio non visibile**: il controllo versione ora si legge nella sezione
  «Aggiornamenti» (ricerca, versione già aggiornata, download, verifica, installazione) e la
  versione appena installata viene usata da quello stesso avvio.

### Added

- **Voci «Acquista» nella barra laterale e pagina di offerta degli add-on**: gli add-on a pagamento
  messi in vendita dal catalogo ufficiale compaiono nel menu con il lucchetto e il distintivo
  «Acquista» e aprono `/addons/offer/{id}`, una pagina di offerta con titolo, premessa, testo,
  immagine, prezzo e i pulsanti d’acquisto configurati dal catalogo (i testi mancanti ricadono sul
  nome e sulla descrizione dell’add-on). Un add-on già compreso nella propria licenza non ha più la
  voce «Acquista» e l’indirizzo rimanda a Impostazioni → Add-on. Il catalogo arriva **firmato**
  (Ed25519) e viene verificato prima dell’uso: se il sito non risponde o la firma non torna le voci
  «Acquista» **non compaiono affatto** e la pagina d’offerta risponde 404, senza rallentare le
  pagine (un tentativo fallito non si ripete per 15 minuti e una copia verificata più vecchia di
  7 giorni non viene usata).
- **Edizione desktop (nessun server)**: Socly si installa come un normale programma su Windows e
  Linux — l’installer porta con sé il runtime PHP e un database **SQLite**, quindi non serve né web
  server né configurazione: doppio clic, si apre il browser, si compila il wizard. I dati stanno in
  una cartella dell’utente (`%LOCALAPPDATA%\Socly`, `~/.local/share/socly`), il codice resta in sola
  lettura. **Si aggiorna da solo**: a ogni avvio il launcher cerca l’ultima versione pubblicata
  sulla pagina delle release, scarica il pacchetto del proprio sistema, ne verifica lo SHA-256 e la
  installa nella cartella dati (la versione che non parte viene annullata e resta quella prima); in
  alternativa si installa il nuovo pacchetto sopra il vecchio e i dati restano. L’aggiornamento
  automatico si spegne con `--no-update` (una volta) o con `SOCLY_DESKTOP_AUTO_UPDATE=false` nel
  `.env` della cartella dati; il launcher fa anche una **copia di sicurezza del database** al giorno
  (le ultime 7 restano in `storage/backups`) e si ferma con `socly --stop`. Funziona anche offline
  (aggiornamenti, invio e-mail, ricerca RUNTS e geocodifica si disattivano da soli). Le release
  pubblicano `SHA256SUMS` con lo SHA-256 di ogni pacchetto e, quando la chiave di firma del canale
  è configurata (segreto `SOCLY_OTA_SIGNING_KEY` del repository), anche la sua firma
  (`SHA256SUMS.sig`); il launcher verifica la firma prima di scaricare **quando** la chiave
  pubblica è in `desktop/ota_key.php` — finché è vuota controlla lo SHA-256, cioè che il pacchetto
  sia arrivato intero, non chi lo ha pubblicato. Limiti: un solo operatore per installazione,
  edizione base senza add-on. Dettagli in `docs/DESKTOP.md`.
- **Database SQLite**: lo schema MySQL/MariaDB viene tradotto in una copia SQLite generata
  (`database/migrations_sqlite/`) e le funzioni MySQL usate dall’app (`YEAR`, `DATE_FORMAT`, `IF`,
  `CONCAT_WS`, `FIELD`, …) sono emulate sulla connessione SQLite; il codice applicativo resta uno solo.
- **Installazione VPS con un comando**: `bin/install/vps.sh` su una Debian/Ubuntu pulita scarica il
  repository in `/opt/socly`, prepara PHP, MariaDB, Composer, database, `.env` e migrazioni e attiva
  il servizio `socly.service` (systemd) con il server PHP integrato; stampa l’indirizzo del wizard e
  verifica che risponda. Opzioni `--dir`, `--port`, `--url`, `--user`, `--branch`, `--with-ocr`,
  `--no-service`, `--check`, `--plan`.
- **Installer pubblicati sulle release di questo repository**: ogni versione pubblica gli eseguibili
  `SoclySetup-<ver>-windows-x64.exe`, `socly_<ver>_amd64.deb` e gli archivi portatili
  (`socly-desktop-<ver>-windows-x86_64.zip`, `socly-desktop-<ver>-linux-x86_64.tar.gz`),
  scaricabili senza account GitHub dalla pagina delle release.
- **Le scadenze fiscali entrano nello Scadenzario**: ogni gruppo di ritenute da versare compare
  come scadenza alla data del suo F24 (tipo **Versare ritenute con F24**, importo e tipi di ritenuta
  nelle note) e sparisce da sola quando colleghi l’F24 in Ritenute fiscali; il calendario annuale
  aggiunge Certificazione Unica (16 marzo), deposito bilancio RUNTS (30 giugno), Modello Redditi
  ENC (30 settembre) e Modello 770 (31 ottobre) per l’anno in corso e il successivo. Le scadenze
  fiscali automatiche si possono **segnare come completate** (restano fatte anche dopo i
  riallineamenti), quelle inserite a mano della stessa categoria non vengono duplicate, e dalla
  riga si apre direttamente **Ritenute fiscali**.
- **«Decreto ente pubblico» nel preventivo**: il box del preventivo ospita ora i dati del contributo
  pubblico — ente di riferimento, data, **spesa ammessa** (l’importo riconosciuto a preventivo), il
  **contributo concesso** con la sua percentuale sull’ammessa e, se l’ente lo prevede, la **quota dei
  volontari**: un importo figurativo, calcolato come percentuale della spesa ammessa, che il decreto
  imputa al lavoro volontario. Serve a sapere subito se il tetto del contributo copre il consuntivo:
  nel **confronto** il preventivo mostra quanto la spesa ammessa si è scostata dal preventivato, la
  spesa ammessa mostra che percentuale copre il contributo e sotto i KPI una riga dice quanto
  **manca di spese documentate** per arrivare al tetto — oppure quanto è stato speso **oltre** il
  tetto, che resta a carico dell’associazione. La quota dei volontari non è denaro: si accende e si
  spegne nel confronto (`?quota=1`) e non entra mai in Prima cassa né nel Modello D. Il blocco si
  compila e si modifica in qualsiasi stato del preventivo, senza sbloccare le voci preventivate.
- **Ritenuta d’acconto sui movimenti in uscita**: la scheda del movimento ha un nuovo riquadro
  «Ritenuta d’acconto» (sopra «Documento») con la casella *«Per questo movimento è stata fatta una
  ritenuta d’acconto»*. Attivandola si indica l’aliquota e se l’importo inserito è **netto** o
  **lordo**; il riquadro mostra il calcolo dal vivo (**netto + ritenuta = lordo**) e che cosa
  **concorre a bilancio** (il lordo), mentre in Prima cassa esce dal conto il netto pagato. Nella
  lista movimenti e nel popup dei movimenti la riga porta il lordo e la ritenuta accanto all’importo
  pagato; il confronto preventivo/consuntivo delle voci usa il lordo. La scheda mostra l’importo nel
  formato in cui è stato inserito, così un secondo salvataggio non applica la ritenuta due volte.
  L’importo che **concorre a bilancio** è il numero importante: nel riquadro della ritenuta compare in
  grande, e sotto «Importo e data» una riga affianca l’**importo del movimento** (in grigio, quello che
  esce dal conto) e, a destra, il **lordo che concorre a bilancio**, aggiornati mentre si scrive.
- **«Riferito all’anno precedente» nei centri di costo / progetti**: nella scheda del movimento la
  casella accanto al menù dei centri di costo / progetti fa comparire il preventivo dell’anno
  precedente, così una spesa di gennaio può essere attribuita a un capitolo dell’anno prima; il
  movimento resta datato nell’anno corrente ma concorre al bilancio di quell’anno (l’imputazione non
  viene più riportata all’anno della data). L’applicazione di una classificazione suggerita rispetta
  la scelta: la voce dell’anno precedente resta dov’è.
- **Prima cassa**: sotto «Liquidità disponibile oggi» ci sono ora le **card compatte di tutti i
  conti** (saldo e movimenti dell’anno, clic per filtrare), al posto dei due riquadri «Cassa
  contanti» e «Banche e altri conti».
- **Bilancio annuale grafico**: ogni scheda anno di «Preventivi e bilanci» ha un pulsante **“Bilancio”**
  che apre la scheda *Bilancio annuale* di quell'anno (`/budgets?tab=bilancio&year=YYYY#bil-bilancio`).
  La scheda ha ora cinque grafici in più, tutti dai dati già calcolati del consuntivo: **preventivo vs
  consuntivo** (entrate e uscite, barre chiare per il preventivo e piene per il consuntivo), **saldo
  nel tempo** (giacenza di cassa a fine mese), **storico pluriennale** (entrate e uscite degli ultimi
  cinque anni), **riepilogo RUNTS** per sezione e **saldi per conto** (i conti in rosso in colore
  d'accento). Dove i dati mancano (RUNTS non compilato, nessuno storico) il pannello mostra il segno
  “—” invece di un grafico vuoto. Le card dei grafici seguono lo stesso **layout per utente** di
  dashboard e statistiche (sposta su/giù, trascina, nascondi, larghezza 1/3–2/3–3/3, **copia come
  immagine PNG**) e l'**esportazione PDF** del bilancio riporta ora tutti i grafici come immagini
  vettoriali, pronte da stampare. Corretta anche l'etichetta «Saldo nel tempo», che usciva come chiave
  di traduzione non risolta.
- **Riconciliazione ordini Amazon** (add-on 1.3.2): nuovo pulsante **“Panoramica ordini Amazon”**
  accanto a “Prima cassa” in cima alle quattro pagine del wizard, che apre
  `/treasury/amazon-orders/overview`: tutto quello che è stato comprato su Amazon, dal più recente e
  raggruppato per mese — copertine degli articoli, numero ordine, data, articoli con importo, totale
  e il **movimento di Prima cassa** che l'ha pagato (si apre nel popup, la panoramica resta sotto).
  In alto i totali (speso, ordini, articoli, abbinati a Prima cassa, da abbinare con il relativo
  importo) e il **bilancio per anno** con l'anno cliccabile; filtri per anno, stato (abbinati / da
  abbinare) e ricerca libera su numero ordine, articolo, ASIN e venditore, con i filtri nell'URL. La
  pagina mostra i 300 ordini più recenti e lo dichiara quando ce ne sono di più.
- **Riconciliazione ordini Amazon** (add-on 1.3.0): l'abbinamento ora usa il **numero di addebito**
  del report Amazon (`charge_id`): le righe con lo stesso numero sono ciò che la carta ha pagato in
  un'unica operazione, quindi la loro somma e la data di pagamento vengono confrontate con il
  movimento (finestra 10 giorni, tolleranza 1 centesimo) — è la regola più precisa e gestisce anche
  gli ordini che Amazon ha spezzato in due addebiti. La decisione ricorda l'addebito, che diventa il
  vincolo: l'ordine resta libero per il suo altro addebito. Il passo “Matching & Note” esamina i 300
  movimenti Amazon più recenti invece di 60 (e lo dice quando ce ne sono di più), la finestra
  dell'ordine singolo passa da 5 a 7 giorni e le differenze di pochi euro (fino a 2 €) diventano una
  proposta **“Da verificare”**: confidenza bassa, mai confermata da “Conferma tutti”, nota con la
  differenza di importo. Il passo “Import & Analisi” mostra la **copertura per anno** (gli anni con
  ordini e nessun movimento Amazon sono dichiarati non riconciliabili) e un pulsante ignora in blocco
  i movimenti del periodo importato senza proposta (Prime, spedizioni, servizi cloud), reversibili uno
  per uno. Su un report reale (279 ordini, 160 movimenti): da 38 a 144 abbinamenti, 16 movimenti
  senza proposta.
- **Riconciliazione ordini Amazon** (add-on 1.2.3): il passo “Verifica & Fatture” mostra ora **i campi
  fattura** di ogni movimento abbinato — tipo di documento, oggetto, scadenza pagamento, flag
  “pagamento fattura” e presenza del **file** della fattura (con link per aprirlo) — e segnala con
  l'indicatore **“Fatture senza file”** i movimenti che hanno il numero ma non il documento.
  Applicando una fattura proposta dall'add-on Agenzia delle Entrate vengono scritti nel movimento solo
  i campi ancora vuoti (tipo `Fattura` sulle uscite, oggetto venditore + numero, pagamento fattura) e
  viene allegato il **file vero** della fattura AdE: il PDF se l'estensione l'ha scaricato, altrimenti
  l'XML della fattura elettronica, archiviato nel repository documenti e collegato al movimento. Se la
  fattura AdE non ha file non viene inventato nulla: la riga resta “senza file”. La proposta dichiara
  prima cosa scriverà (file disponibile e campi che verranno compilati) e il messaggio di conferma dice
  se il file è stato allegato. I campi già compilati dal tesoriere non vengono mai sovrascritti.
- **Riconciliazione ordini Amazon** (add-on 1.2.2): il passo “Matching & Note” ha **due schede**,
  **“Da abbinare”** (proposte del matcher, movimenti senza candidato e movimenti ignorati) e
  **“Abbinati”** (confermati dal matcher e scelti a mano), ognuna con il proprio contatore; sopra
  l'elenco si filtrano gli ordini per **anno**, **venditore** e **testo libero** (numero ordine,
  titolo articolo, ASIN, causale o beneficiario). Scheda e filtri stanno nell'indirizzo
  (`?tab=todo&anno=2025&venditore=…&q=…`), quindi restano dopo conferma, abbinamento manuale,
  “ignora” e “ripristina”, e si possono ricaricare o condividere; i contatori e “Conferma tutti”
  guardano sempre tutti i movimenti esaminati, non solo quelli visibili con i filtri, e l'elenco
  “Ordini non ancora abbinati” segue gli stessi filtri. Tolto dal passo 3 il pulsante **“Scarica le
  immagini dei prodotti”**: le copertine degli abbinamenti già confermati si recuperano da sole, una
  dozzina di movimenti a ogni caricamento del report. Ricaricare un file già caricato non mostra più
  l'avviso di file duplicato: ordini e articoli restano quelli di prima.
- **Riconciliazione ordini Amazon** (add-on 1.2.1): rifinito il passo “Matching & Note”. La **nota**
  scritta nel movimento dichiara sempre lo **stato della fattura**: numero e data quando il movimento
  la porta già, altrimenti `Fattura: da verificare`, riga che il passo “Verifica fatture” sostituisce
  con la fattura vera quando la collega. I dialoghi di conferma non sono più marcati come distruttivi:
  resta l'opzione **“non chiedere più per 30 minuti”** e durante l'invio l'overlay dice
  **“Associazione”** invece di “Eliminazione”. Sopra l'elenco dei movimenti il pulsante **“Conferma
  tutti e scrivi nota”** conferma in un clic tutti gli abbinamenti proposti in pagina (stessa logica
  della conferma singola, esito con i conteggi). Corretta la cella azioni delle tabelle di matching e
  verifica fatture, che lasciava uno spazio vuoto dopo l'abbinamento. Nella scheda del movimento di
  Prima cassa la card **“Prodotti acquistati”** sta **in linea** con il ritaglio dell'estratto conto
  (una riga invece di due), con i dettagli del prodotto a sinistra e la foto più grande (120 px); lo
  **zoom** si apre in un popup che adatta l'immagine in verticale e in orizzontale, senza barre di
  scorrimento (compaiono solo ingrandendo oltre il 100%).
- **Riconciliazione ordini Amazon** (add-on 1.2.0): le **foto dei prodotti** degli ordini abbinati. In
  “Matching & Note” ogni ordine mostra le miniature dei primi articoli (`ASIN` → copertina Amazon,
  oppure l'URL di immagine del CSV quando punta a un host Amazon): la copertina viene scaricata una
  sola volta, validata (un ASIN inesistente risponde con un 1×1, quindi si scartano le immagini
  troppo piccole) e archiviata in Verbali e documenti come *Foto dei prodotti*. Confermando
  l'abbinamento le foto vengono collegate al movimento: la scheda di Prima cassa mostra la striscia
  **“Prodotti acquistati”** con l'anteprima ingrandibile, solo quando ci sono immagini. Togliendo o
  ignorando la decisione le foto si sganciano; il pulsante “Scarica le immagini dei prodotti” nel
  passo 3 collega quelle degli abbinamenti già confermati. Le foto non compaiono nell'elenco
  predefinito dell'archivio documenti (come i ritagli dell'estratto conto) e si ritrovano filtrando
  per categoria.
- **Riconciliazione ordini Amazon** (add-on 1.1.1): in “Matching & Note” ogni riga dei “Movimenti con
  controparte Amazon” mostra sotto l'ordine anche il **movimento di Prima cassa** trovato dal
  matcher o scelto a mano (`Movimento di Prima cassa #12 · 12/03/2026 · € 145,90`). Ogni link che
  esce dal wizard — il movimento di una riga, i movimenti elencati nell'analisi dell'import, “Apri il
  movimento” nella verifica fatture — si apre in un **popup** con la scheda in un iframe
  (`embed=1`): il wizard resta dietro e chiudendo il popup si torna allo stesso passo, e se il
  movimento è stato salvato la pagina si aggiorna. L'avviso del passo 2 compare **solo se manca una
  colonna obbligatoria**: le righe scartate (ordini annullati, righe mai spedite) sono normali nel
  report completo e restano elencate sotto con il motivo.
- **Riconciliazione ordini Amazon** (add-on 1.1.0): il caricamento legge il **report “Items”
  completo** di Amazon Business, esportato con tutte le colonne — l'**importo netto dell'articolo**
  (`Totale netto dell'articolo` / `Item Net Total`, IVA inclusa: è quello che la carta paga), il
  totale netto dell'ordine, la quantità, il titolo e il venditore dell'articolo, l'identificativo di
  addebito e la data di pagamento. La versione precedente conosceva solo la colonna “Importo
  articolo”, che quel report non contiene, e rifiutava il file con “Colonne obbligatorie mancanti”.
  Gli ordini annullati e le righe con quantità 0 vengono elencati tra le righe scartate invece di
  gonfiare il totale dell'ordine, il totale salvato è quello dichiarato da Amazon e l'abbinamento usa
  la **data di pagamento** quando manca la data di spedizione (è il giorno più vicino alla
  registrazione in banca). Il passo 1 è più corto: un solo link diretto alla pagina del report, via
  le schede su colonne, ritardo dell'addebito e formato di date e importi (il file si riconosce da
  solo) e il consiglio di esportazione è “un anno”. In “Ordini senza addebito” un ordine pagato in
  più addebiti Amazon lo dice.
- Gestione prestiti: **Registra restituzione** and **Registra rimborso** now ask first whether the
  settlement is already in the cash book. **“Associa un movimento esistente”** searches the
  settlements of that side — by date, amount, description or counterparty — and links the picked one
  to the open loan chosen in the same dialog: the loan of the same counterparty is preselected, and a
  movement that already has a link carries a “già collegato” tag. **“Registra un nuovo movimento”**
  opens the movement form exactly as before (and so does the button when JavaScript is off). Only
  movements the link accepts are listed: counted (approved or cash), not superseded, of the
  settlement categories valid for that direction.
- New add-on **Riconciliazione ordini Amazon** (add-on 1.0.0): a four-step wizard that imports the
  Amazon Business “Items” CSV report, reconciles it with the Amazon charges already in Prima cassa
  and checks the invoice of every matched order. The import report lists the detected columns, the
  skipped rows with their reason and the duplicate uploads; matching proposes the order with the
  same amount within 5 days of shipment, or the sum of two or three orders of the same week, and
  the operator can confirm, pick another order, mark a charge as “not to reconcile” or restore the
  proposal. Confirming **appends** the reference note (order numbers, items, delivery date, seller)
  to the movement notes without ever overwriting what is already written. The last step shows
  whether the invoice is already in the movement, applied by the add-on or missing, and proposes
  the purchase invoice from the Revenue Agency invoices add-on when that add-on is active.
- **Import estratto conto** (add-on 1.6.0): l'import non scrive più un secondo movimento quando in
  Prima cassa c'è già lo stesso movimento — prima di registrare ogni riga l'**elenco dei movimenti
  viene riletto**: se una riga corrisponde a un movimento esistente (codice SEPA/POS/disposizione,
  oppure stesso giorno, stesso importo e stessa causale) la riga viene **collegata** a quel movimento
  e i campi vuoti completati, e il report e il registro di audit li contano tra i “collegati”. Una
  riga con lo stesso giorno, verso e importo di un movimento scritto con un'altra parola non crea più
  un doppione in silenzio: l'operatore viene avvisato di quale movimento è già presente. L'import
  **dimostra anche che l'estratto conto torna**: i saldi iniziale e finale stampati sui banner *Saldo
  iniziale/finale* vengono letti (mai importati come movimenti) e conservati sul documento e, se
  saldo iniziale più righe lette non fa il saldo finale, la schermata di revisione lo dice **prima**
  dell'import (`balance_mismatch`). Subito dopo l'import il saldo finale dell'estratto conto viene
  confrontato con il saldo di Prima cassa di quel conto alla data dell'estratto conto: una differenza
  compare nel report e nel registro di audit (evento `treasury.bank_statement_balance_mismatch`).
- Bank-statement import (add-on 1.5.11): the decisions already taken by the operator are applied by
  the anomaly analysis too. The re-read of an archived statement now goes through the same learned
  values as the upload — renamed counterparties, learned category/payment method/RUNTS line/cost
  centre and remembered missing counterparties — so a kind of line already decided does not come
  back as “Da correggere” on every verification. The rows confirmed in the import summary are
  fingerprinted when they reach Prima cassa (same fingerprint as “Questo movimento è corretto”), so
  the next analysis does not propose them again; values read literally from the PDF are never
  overridden.
- Prima cassa: when a movement imported from a bank statement has **no excerpt**, its card offers
  **“Genera ritaglio da estratto conto”** (bank-statement add-on 1.5.10). The repair is scoped to
  the archived statement(s) that can contain that row, runs with the usual progress overlay and
  reloads the page so the crop appears; other movements of the same statement are completed in the
  same pass. A movement that did not come from a statement, already has the excerpt, or has no
  archived statement covering its date gets its own message instead of doing nothing.
- **Settings → Operazioni periodiche**: a small scheduler for the tasks Socly runs by itself. Each
  operation has its frequency, an enable switch, the last/next run and a **Esegui ora** button; the
  same registry runs automatically on authenticated requests (a check at most every 5 minutes) and
  from `php bin/maintenance.php` (a real cron, when the host provides one). The first two jobs are
  the recurring cash-book entries and the counterparty→member linking described below.
- Gestione Controparti: the counterparties written as a member (**first and last name in any
  order**) are linked to the member profile, so the movements show the member instead of a generic
  supplier and the typed name is cleared (the audit log keeps what was linked). The linking runs
  automatically when a member is created or renamed, after a member import, every day through the
  scheduler, and on demand with **Collega i soci** in Gestione Controparti. A name shared by two
  members is left untouched (ambiguous), so the wrong profile is never guessed. The cash-book search
  also matches the member's name, so a linked movement stays findable by the person.
- Lists with endless scroll (treasury ledger and member archive): **“select all” now asks** whether
  the operator means the **whole filtered set** or only the rows already loaded. The whole-set
  choice posts the current filters instead of thousands of ids, so the server resolves the rows
  with the same conditions as the list (PHP form limits never truncate the selection), the counter
  shows the real total and the rows that arrive while scrolling join the selection. Unchecking one
  row falls back to the visible rows; cancelling selects nothing.
- Prima cassa: the top band shows **restricted funds** (security deposits and member loans, money
  held for third parties) next to the **free liquidity**, each with a link to its register.
- Pause mini-game (“Stiamo lavorando per te”): the bubbles no longer end after ten pops — the field
  is endless and every pop makes the bubbles faster. A proper scoreboard shows the current score,
  the operator's best and the **all-time record with the name of the holder**; the record is stored
  server-side (`pause_game_scores`, `/pause-game/score`) and shared by every user. The
  “Nessun dato è a rischio…” line and the “N bolle scoppiate” counter are gone.
- Bank-statement import: an unreadable amount now has **Riprova a leggere la cifra** on the review
  card, with six alternate crops/OCR modes on the same line. If the number still cannot be read the
  card offers **Copia log completo** / **Scarica log completo** (attempts, OCR words and crop boxes
  appended to the same diagnostic log), so the value can be analysed instead of retyped.
- Board voting: **Esporta PDF** replaces “Stampa / PDF”. The results report (summary, outcomes,
  participation register and, for open polls, the individual ballots) opens inline in the browser
  with the association branding, ready to print from the PDF.
- Documents: a document in **Draft** status can now be deleted from its detail or edit page with a
  double confirmation. Approved, signed and archived documents remain immutable; the deletion is
  recorded in the activity log.
- Org chart: the vice-president office is no longer monocratic, so an association can record two
  (or more) vice presidents. The chart shows every assignee plus the “Add” node, and a migration
  clears a legacy `is_unique` flag on the role.
- Session expiry warning: 30 seconds before the idle timeout a card with a countdown ring and a soft
  chime says the session is about to end, with a “Stay signed in” button that renews it in one click.
  The idle timeout is configurable with `SESSION_IDLE_MINUTES` (never below 15 minutes) and long jobs
  (statement audit, imports, in-app update) keep the session alive without ever triggering it.
- Maintenance console: when the platform **SuperAdmin** signs in, the dashboard opens with a technical
  card (“Benvenuto Socly SuperAdmin”) showing who is connected, when the session started, the previous
  sign-in, the last 3 operators who signed in (name + username/email, time and IP), and the last 5
  ERROR / WARNING lines from the application log (redacted and truncated). The panel never renders for
  association users, and the pre-login greeting endpoint only returns a static heading for that account
  (no logs, no IPs, no login history before authentication).
- Prima cassa: the advanced filters now include an **amount range** (“Importo da / a”, both
  inclusive). Values are read like the movement form writes them (1.234,56 or 1234.56), a reversed
  range is taken as “between”, and the range narrows everything that follows the ledger — totals,
  endless scrolling, paging links and “select all filtered”.
- Activity log: the periodic operations now appear with their own name. Every row written by a cron
  job (recurring entries, counterparty linking, scheduler runs and failures) is attributed to
  **“Cron: <job>”** instead of the generic “Sistema”; the actor filter has a dedicated **Cron** entry
  and the maintenance console links straight to the log.
- Bank-statement import: Intesa Sanpaolo “Operazioni di conto” / Lista movimenti model
  (signed single IMPORTO column; separate from the Conto Business Insieme estratto).
  Large Lista movimenti PDFs no longer re-OCR every date row (that step could hang the
  upload on “Ricostruzione dei movimenti…” for many minutes). Upload analysis allows a
  full 5-minute window; the progress UI is paced for that limit.
- Resource busy lock: while an operator runs a heavy job (bank-statement anomaly check /
  excerpt repair, or an in-app update), other users and other browser tabs see a pause
  message with that person’s name until the job finishes or the lock expires. Presence
  dots keep updating during the pause. The pause overlay now shows clearly who started
  the job (not only the operation title).
- Login greeting: the sign-in card now reads “Buongiorno / Buon pomeriggio / Buonasera
  <nome>” with “Bentornato/a” under it (from the operator profile) instead of the generic
  “Accesso / Sto entrando…” copy.
- Operator accounts now collect gender (required, used for the welcome greeting) and an
  optional birth date, in the admin user editor, the inline Settings form and the setup
  wizard.
- Prima cassa: the **previous/next arrows** of the movement card now stay inside the filtered and
  sorted list the operator came from — the same `ret` state the ledger hands to the card — and also
  say in their tooltip how many movements are still left on each side (“ne restano 12 prima”, “ne
  restano 3 dopo”). A record that the filters currently exclude (just reclassified, another month)
  is ranked inside that set instead of making the arrows walk the whole register, and the amount
  range now survives the trip too (it was the only ledger filter missing from the return state).
  The wait card also names the record being opened — counterparty, date, amount and type (“Sto
  aprendo il movimento di Banca Intesa San Paolo del 06/08/2026 di 120,00 € · Entrata”) — instead of
  a bare date.
- Prima cassa: the **“Possibili movimenti doppi”** warning is now actionable. In the movement card
  (“Anomalie da controllare”) every id of the group opens that movement's card — the current one
  stays plain text — and the **“Verifica movimenti doppi”** review lists each row with its id
  linked, so the copies can be read side by side before choosing the keeper. Both links return to
  where the operator came from (the card or the comparison).

### Changed

- **Add-on: icona e voce di menù più corta** (agenzia_entrate_invoices 2.0.6,
  amazon_orders_reconciliation 1.3.1, bank_statement_import 1.6.1, board_voting 1.2.6,
  internal_forum 1.1.4, tablet_enrollment 1.0.10): ogni add-on dichiara ora la propria **icona**
  nella voce di menù (`registerMenu()` `icon` — ricevuta, carrello, banca, scheda, chat, firma) e
  l'etichetta si accorcia — «Fatture AdE», «Ordini Amazon», «Estratto conto», «Votazioni»,
  «Forum», «Iscrizione» — così il menù laterale resta leggibile anche con tutti gli add-on attivi.
  Le etichette sono tradotte in italiano, inglese e tedesco.
- Prima cassa: **“Modifica selezionati”** keeps the year-scoped fields honest. When the selection
  spans more than one exercise — or, with “tutti i filtrati”, when the ledger filter does not pin a
  single year — **Centro di costo / Progetto** and **Voce del bilancio consuntivo (Modello D)** are
  disabled, each with the reason under the field, instead of being applied to movements they do not
  belong to; with a single exercise the cost-centre list offers only that year. Changing the type
  still resolves the cost centre in each movement's own year (a 2025 movement gets the 2025 line, a
  2026 movement the 2026 one, matched by label when the exercise changes).
- Prima cassa: the top band is now built on **two perspectives**. On the left the **liquidity
  available today** (total, split between cash on hand and banks/other accounts, opening balances
  included); on the right an **exercise switcher** — a compact control card (“Esercizio in esame”)
  with ‹ / › arrows around the year list, current year by default and the same filter as the ledger,
  laid out on a single line together with the **Bilancio** / **Conti finanziari** links — that drives
  the **result of the year**, the entrances/expenses of that year, the **budget
  comparison** (expense and income percentages with the traffic-light status and a link to the
  comparison) and the **restricted funds** with the free liquidity. Wallet cards keep today's
  balance and show the flows of the selected year.
- Prima cassa: the **“Apri gruppo”** link on a duplicate warning now reads **“Verifica movimenti
  doppi”** and opens a review panel instead of a bare filter. The panel lists the whole group (date,
  description, wallet, amount and id), lets the operator choose the movement to keep (the oldest by
  default) and deletes the copies with a double confirmation; the kept row stays untouched, every
  deletion goes to the activity log, and the warning itself now says “Possibili movimenti doppi”.
- Maintenance console: compact and collapsible. Under the identity rows, five sections (**Cron and
  periodic jobs**, **Outbound mail**, **recent operators**, **errors/warnings**, **environment**)
  expand on demand and their headers already carry the numbers. New facts: whether the scheduler ran
  (last automatic sweep and last check), each job with its state, last and next run, the outbound mail
  counters (sent today, last 7 days, total, failed attempts and last send) and version / edition /
  PHP / database / timezone.
- Panoramica: every time-based figure now belongs to the **current year**. The cash-book KPI boxes
  (balance at 31/12, income and expenses), the “latest movements” list and all eight charts
  (income/expense, category splits, month by month, running balance, liquidity per account at 31/12,
  top counterparties, approval status) are bounded to the exercise, and so are the members-tab time
  series (collections and new members from January to the current month). Each card states the year it
  refers to; the archive slices (types, dues status, cards) still describe the situation today.
- Live filters (members, treasury ledger, documents, deadlines, audit, suppliers): text fields now
  apply **3 seconds after the last keystroke** (selects and checkboxes stay immediate), so typing a
  word reloads the list once, when the “Aggiorno l'elenco” card is really needed. The focus is also
  restored to the right field when a page carries more than one filter form (the year picker in
  Prima cassa above the ledger filters).
- Recurring cash-book entries are generated by the new periodic scheduler (hourly, with its own
  switch) instead of a dedicated hook on the cash-book page: the entries are the same, but the
  operation now appears with the others in Settings → Operazioni periodiche.
- Pause page (heavy job running): the heading now reads **“Procedura lunga in corso”** instead of
  “Stiamo lavorando per te”, the Socly mark is shown, and the overlay other sessions see carries the
  **estimated end** as well. The bank-statement audit refreshes that estimate at every heartbeat with
  its own pace, so the countdown follows the real work instead of a flat per-operation default.
- Bank-statement page: the “Add-on x · parser y” line under the title is gone; the versions stay in
  the diagnostic log and in the verify badge (add-on 1.4.84).
- Settings: the configuration index folds to an **icon rail** on desktop (toggle on the index, the
  preference is remembered, labels stay in the DOM for screen readers) and each macro-area opens its
  sections in a flyout while the rail is active — the same pattern as the sidebar.
- Database: a failed statement is logged with its SQL text (placeholders only, never the bound
  values), so a crash report says which query broke without writing personal data to the log.
- Gender labels: the Italian UI now reads **“Uomo” / “Donna”** (previously “Maschio” / “Femmina”) in the
  member and operator forms, minute attendance, statistics, PDFs and the tablet enrolment kiosk. The
  CSV import keeps accepting the old words (and “male/female”, “Herr/Frau”, …) as synonyms.
- Documents: bank-statement crops (“Ritagli dell’estratto conto”) are no longer counted as
  documents and stay out of the default archive, so the KPI cards show how many real documents
  exist. They remain reachable by selecting their category or from the treasury movement.
- Bank-statement “check all statements”: if a full audit finished less than an hour ago,
  the operator can reopen those results instead of re-running OCR on every PDF.
- Bank-statement verify: bulk “fix all dates / amounts” with confirm, count and ETA;
  ledger-only rows without a covering archived statement are listed as ignored (not actionable).
- Session idle timeout no longer logs anyone out in the middle of a heavy job (statement
  audit, excerpt repair, in-app update): the holder’s session stays alive until the job ends.
- Resource-busy pause shows the operation name first and “Started by … at …”, and hard-unlocks
  the instance after at most 30 minutes.

### Changed

- Maintenance SuperAdmin: the hidden account is now labelled **“SuperAdmin www.socly.it -
  Assistenza Remota”** (it was “SOCLY Platform”) in the maintenance console and in the header; the
  users row and an already-open session are refreshed automatically on the next page load, and legacy
  rows stay hidden everywhere.
- Pause game (“Scoppia le bolle”): bubbles now travel across the playfield and bounce off the walls
  and off each other; every popped bubble speeds the whole field up (+15% each, capped at 2.5×) and
  the hint says it. Still keyboard accessible; with `prefers-reduced-motion` they only drift slowly,
  and the game loop no longer stops when the overlay is attached after start-up.
- Documents: Estratti Conto list newest reference period first (year, then month).
- Document repository: `annotate()` can update `original_name` so downloads match the archive title.

### Changed

- Treasury movement edit: statement excerpt opens in a zoomable popup (same UX as statement
  verify) and the on-form preview is twice as large; open ledger anomalies show the triangle
  mark next to the relevant fields with the reason on hover.
- Bank-statement ritagli: storing an excerpt is idempotent — at most one live crop per
  cash-book movement (same image is reused; a different cut replaces the previous one).
- Gestione Controparti: list ordered by number of movements; similar spellings are suggested
  for aggregation into one canonical name.
- Gestione Controparti: the merge button reads “Aggrega tutti con …”; the canonical target is the
  spelling used by **most movements** (the operators' habit wins), and only when the top spellings
  are tied does the **longest** one win (the most complete label, e.g. “Amazon Italia Srl” over
  “Amazon”). Trailing punctuation does not make a name “longer”.
- Gestione Controparti: each merge suggestion offers “Mostra questi movimenti” (secondary button)
  to open every spelling of the group in the movements dialog before aggregating.
- Bilancio Preventivo: year cards oldest → newest; the current calendar year is highlighted when
  a preventivo exists for it.

### Fixed

- Gestione prestiti: a settlement linked by hand to a loan now closes that loan even when it is
  dated **before** the loan. The link is kept while the register walks the movements of the
  counterparty and applied when the chosen loan opens, up to its residual and to that loan only: the
  loan card shows the repayment and the outstanding drops, instead of listing the movement as
  “senza prestito collegato” and leaving the loan untouched. A link pointing at a loan that never
  opens (edited away, superseded) still leaves the settlement in the register as unmatched.
- Anomaly log: the 404s produced by automated scanners no longer count as anomalies. Requests for
  WordPress endpoints (`/wp-json/batch/v1`), exposed configuration dumps (`/configuration.yml`,
  `/core/config/databases.yml`, `/core-cloud-config.yml`), `.env` / `.git` / phpMyAdmin / backup
  probes are still answered with a 404 and recorded at INFO (`http.not_found_probe`) with a bare
  body instead of the full layout, so the anomaly log shows again only the failures an operator can
  act on. A page called with the wrong verb (bots `POST /` and `/dashboard`) now answers **405**
  with the `Allow` header (`http.method_not_allowed`, INFO) instead of a 404 anomaly.
- Prima cassa: **“seleziona tutti i movimenti filtrati”** + modifica massiva no longer answers
  “Seleziona almeno un movimento”. The sheet posts the values to apply (account, category, Model D
  line, cost centre, counterparty…) in the same request that carries the selection, and those names
  are also ledger filters: the server read them as filters, so it looked for the rows that *already*
  had the new value — usually none, and only a subset when some existed. The list state now travels
  in its own `select_scope` field, so the action reaches every filtered movement (skipping only the
  transfers/historical rows it cannot change), and the same holds for approve, delete and the
  account transfer.
- Navigation wait card (“Cambio sezione”): generic links such as **Indietro**, Chiudi, Annulla, the
  pager arrows and the page numbers no longer read “Sto aprendo «Indietro»…”: they show a plain
  “Sto caricando la pagina…”. Named destinations keep their label.
- Prima cassa: the drill-down opened from **“Mostra questi movimenti”** (several spellings of the
  same counterparty) now stays with the ledger across paging, opening a movement and the prev/next
  arrows. The multi-name filter (`names[]`) is carried in the list state and in the `ret` handed to
  the edit page; before, those arrows walked the whole register.
- Navigation wait card (“Cambio sezione / Sto aprendo «…»”): it now disappears after at most
  **5 seconds** instead of waiting for the 30-second safety cap, and immediately when the click opens
  a dialog — a click that does not actually change page can no longer leave the overlay in the way.
  Saving/deleting cards keep the longer cap (a save may legitimately take a while).
- Bank-statement import: a real movement with the merchant code on the amount line (PayPal/POS, e.g.
  `26.10.2026 Paypal *vimeo 4029357733 SI € -1.010,16`) is no longer discarded as a balance remnant —
  the leftover-code noise rules made the movement disappear from the statement, so the ledger row was
  reported as “non in estratto conto”. A dated row with an amount and any text is always a movement.
- Bank-statement import: a row whose **amount cannot be read** no longer accuses the ledger. The row
  cannot be compared, but it proves the day carries a movement: the audit index counts it and uses it
  as a slot when no amount matches, instead of reporting a real movement as missing (add-on 1.5.3).
- Bank-statement import: the OCR date of a full-page pass is applied only to rows that already carry a
  native date or an amount. A match on the description line printed above the row used to invent a
  second, amount-less movement that stole the description and the excerpt of the real one (1.5.3).
- Bank-statement excerpts: **one crop, one movement**. The band is measured on the movement's dated
  line and split at the midpoint with the neighbouring rows *before* the breathing room is added, so a
  two-line description no longer leaks the movement above/below into the excerpt (and no crop is
  squeezed to a sliver). The neighbour list is the whole statement, including the rows already
  cropped. Verified on a real 520-movement statement: 520 crops, 520 distinct files, 0 overlaps
  (add-on 1.5.3).
- Bank-statement excerpts: a crop **never cuts a printed line in half**. The band comes from the text
  runs of the PDF, while the glyphs of a centred description cell sit partly outside it, so the excerpt
  opened/closed with half-height letters. The rendered page is now scanned row by row and the band is
  **widened to the next blank scanline** (never narrowed, so the movement's own lines always stay
  inside); when two movements are separated by a blank gap the split is placed **in the gap** instead
  of at the anchored midpoint, which used to land inside the last description line of the row above.
  A movement split by a page break (description at the bottom of page N, dated line on page N+1) is now
  cropped from the page of its **dated line**: before, its excerpt showed the tail of the movement
  above. The wrong page was born **at parse time** too: a wrapped CATEGORIA fragment (“commissioni”
  under “Imposte, bolli e”) passed the operation-start test and opened the pending block on the page
  above — only **OPERAZIONE**-column text starts a movement now, and `amount_region` is anchored to the
  line that carries the amount instead of the first line of the block.
  Verified on a real 520-movement statement: 520 crops, **0 borders on ink**, 0 sliced lines,
  0 anchored lines lost, each excerpt holding exactly one date and its own amount (add-on 1.5.4).
- Bank-statement excerpts: the excerpt **stays inside its own row**. The ruled table of the statement
  inks the vertical rules on nearly every scanline, so the “widen to the next blank row” pass found no
  blank row *inside* the table and walked past the last line of the movement, up to the end of the
  table: on a real November 2025 statement the excerpt of the 0,50 € fee showed, under it, the
  386,00 € transfer printed in the next row (and the fee line itself was sliced at the top). Table
  rules are now recognised as columns dark on the whole page and ignored, so blank rows exist again
  between printed lines; on top of that the borders computed against the movements above/below are
  handed to the widening and applied **after** it, so the cosmetic pass can never reopen the space
  already closed between two movements. Verified on the same statement (55 movements, 7 pages):
  before, 12 excerpts contained the dated line of another operation — after, 0 (add-on 1.5.5).
- Bank-statement verify screen: the excerpt card crops against the **whole statement**, not against the
  rows the session holds. The verify list built by the audit keeps only the movements still to check
  (226 rows), so the card of a row had no neighbour above/below, the clamp had nothing to clamp and the
  excerpt ran into the next operation: the 0,50 € fee of the November 2025 statement showed the 386,00 €
  transfer under it. The parsed rows are reloaded from the run folder of the row (`audit_token`) and the
  row itself is found by the id after the first “-” (`a157-m22` → `m22`) — the audit rewrites `index`
  with its own counter, and excluding by that index removed the first movement of the statement instead
  of the current one (add-on 1.5.6).
- Bank-statement verify screen: the excerpt image URL carries the add-on version and the response is
  cached for one minute instead of ten, so an update that re-cuts the excerpts is visible on the next
  reload instead of showing the picture of the previous release (add-on 1.5.7).
- Bank-statement excerpts: the audit crop phase, the verify screen and “Ripara ritagli” now resolve the
  same neighbour list — the row still carries the statement token only for two of them, so the token is
  accepted from the caller too. All three produce the same band (0.82646…0.88002 for the 0,50 € fee of
  the November 2025 statement, instead of running into the 386,00 € transfer under it), which matters now
  that the archived excerpts are regenerated from scratch (add-on 1.5.8).
- Bank-statement verify cards: a movement already confirmed — “Questo movimento è corretto”, “Applica le
  modifiche”, “Aggiungi a prima cassa”, “Collega” — no longer comes back because the operator completes
  the **classification** afterwards (cost centre, category, RUNTS line, payment method). The stored
  confirmation covered all nine compared fields, so filling the cost centre of a row that had just been
  checked reopened its card: the confirmation now has a second fingerprint over the **facts a statement
  can prove** (date, direction, amount, description, counterparty), and confirmations saved by the
  previous releases keep working while the statement still proves the same facts. “Aggiungi a prima
  cassa”/“Collega” record the confirmation themselves, so a handled row never comes back. Measured on the
  live archive (855 confirmations): 825 stay closed, 30 come back because the movement was edited after
  the confirmation on a fact the statement proves — typically the POS value date vs operation date
  (add-on 1.5.9).
- Bank-statement audit: the “pages with no rows” notice only reports a **real gap** — a page with
  text and zero rows **between** the first and the last page that produced rows. Cover pages,
  summary/signature pages at the end and blank separators are not a reading problem and are no longer
  reported (the full list stays in `stats.pages_zero_rows` for diagnostics). Text: “Pagine con testo
  ma senza righe” (add-on 1.4.97).
- Bank-statement “Mesi senza operazioni”: it is now a real warning bar (`.alert-warn`, the class the
  design system actually styles — `.alert-warning` was a no-op, so the notice looked like plain
  text; core CSS now accepts it as an alias) and it stands out as a warning (exclamation marker,
  amber left accent) while staying on **one line**: months as badges, description ellipsized (full
  text on hover), no wrapping into three paragraphs. The other audit alerts use the same class
  (add-on 1.4.98).
- Bank-statement “Aggiungi a Prima cassa”: a row whose movement already exists is **linked**, never
  refused with “collegalo invece di crearne un altro”. The card offers “Collega il movimento #N”
  instead of the create form; if the add runs anyway, the service links that movement, completes only
  its **empty** fields from the statement and discards a copy it had just created (add-on 1.4.99).
- Bank-statement verify page: “Applica le modifiche ai **0** movimenti” starts **disabled** (it only
  disabled itself after the first tick) and the “dedotto”/“appreso” badges stay visible on values that
  **match** too, so where Tipologia/Voce comes from is checkable (add-on 1.4.100).
- Bank-statement parsing (**P0**): two operations printed one under the other in the same account cell
  are now **two movements**. Every `MITT.`/`MITTENTE`/`ORDINANTE` opens a block, each block keeps its own
  highlights (one crop, no merged geometry), and a block with its amount but without its dated row is
  declared **“da verificare”** instead of being swallowed by the next one. The counterparty now follows
  the direction: sender for income, beneficiary for expenses — `BENEF.` (the association itself) is no
  longer used as the counterparty of money coming in. `AUDIT_CACHE_VERSION` 6 → 7 (cached audits are
  discarded and re-parsed; the crops already attached to the movements still need a force per row)
  (add-on 1.5.0).
- Bank-statement parsing: on the Intesa estratto conto the dated row with the amount is printed **first**
  and `MITT.`/`COD.DISP.`/causale/**`BENEF.`** follow under it. The first `MITT.` no longer opens the next
  movement, so importo, descrizione, controparte and crop all belong to the same operation (2.250,00 no
  longer carries the wording of the 100,00 transfer). The layout is declared by the model
  (`description_after_date`, Intesa model 1.1.6); models that print the description above the row are
  unchanged. `AUDIT_CACHE_VERSION` 7 → 8, and a pending verification must be re-analysed to get the new
  crops (add-on 1.5.1).
- Bank-statement full audit (“Controlla tutti gli estratti”): the progress card no longer looks frozen
  between two slow PDFs. It names the phase (statement comparison / missing excerpts), the statement the
  **next** tick is about to read (labels are stored when the job starts, before the OCR), a local 1 s clock
  (total elapsed + time spent on the current statement or excerpt), the live counters (matched,
  differences, missing, cash-book-only) and the last three checked statements with their own row and match
  counts. After “Interrompi” the partial counters stay visible above the log/report buttons (add-on 1.5.2).
- Bank-statement audit and verify pages: the “Possibili doppi in Prima cassa” panel is only rendered when at
  least one pair is listed, so a report without duplicates no longer shows a title, a “0” badge and an
  empty table; the already-decided pairs remain a counter inside the panel when it is shown (add-on 1.5.2).
- Bank-statement movement dialog (“Apri #id” and “Aggiungi a Prima cassa”): “Chiudere senza salvare?” is
  asked only when the embedded card really holds unsaved values — the form is snapshotted when it loads and
  compared after a real input/change/click, so opening and closing, moving the focus, a pre-filled add card
  left untouched or an edit reverted by hand no longer raise the question. A rejected save still asks; a
  saved card closes silently (add-on 1.5.2).
- Add-on packages: `socly_addons_publish_path()` now hands the package **and its folders** to the
  web-server group (`chgrp` + `0775`, group resolved from `SOCLY_WEB_GROUP` or
  `www-data/apache/nginx/httpd`), like `tools/addons build`. Publishing as the CLI/site user used to
  leave `root:root 0640` files that the panel could not read for reinstall/rollback.
- Bank-statement “Possibili doppi”: wording-only pairs now also require the **same counterparty** and
  skip **recurring labels** (commissione, canone, abbonamento, rata, interessi, competenze, spese,
  Gebühr): a recurring fee one day apart (month border) is no longer offered as a duplicate. They
  pair only by transaction code (add-on 1.4.96).
- Docs: the nginx section explains that `/assets/…` must be served from `public/assets/` (explicit
  `location /assets/` alias when the app is mounted under a sub-path), otherwise `/assets/js/app.js`
  returns 404 and the PHP legacy redirect cannot help.
- Bank-statement “Possibili doppi”: fewer false positives. Pairs without a transaction code are now
  only reported when they are **one day apart** (the ten-day window flagged recurring 0,50/0,80 €
  commissions as duplicates); the distance in days is always shown. **“Cancella tutti”** only removes
  pairs with a real **transaction code** (`bulk_delete`), the wording-only pairs are manual.
  Pairs where both copies are already decided (accepted/ignored) — or one is protected and the other
  is the copy linked to the statement — are no longer listed one by one: a single counter summarises
  them, and no deletion is offered (`delete_id = 0`, `both_linked`) so the audit cannot be left with
  a “missing” statement row (add-on 1.4.95).
- Session: an idle tab no longer signs the operator out on its own timer. The client asks the server
  (`/session/ping`) and redirects to the login page **only on a real 401**, so a second tab, a heavy
  job holding the lock or a tab woken after sleep can no longer produce “Sessione scaduta” right
  after signing in (the loop where re-login was immediately expired again).
- Legacy paths from old bookmarks and cached pages (`/admin`, `/assets/app.css`, `/assets/app.js`)
  now redirect to the canonical page/asset instead of logging an `http.not_found` anomaly on every
  load.
- Bank-statement “Possibili doppi”: accepted and ignored movements are **never** offered as the copy
  to delete; when both copies are protected the pair shows “verifica a mano” and no delete button,
  the bulk action counts the real victims and the server rejects protected ids even with a forged
  POST (add-on 1.4.94).
- Bank-statement “Possibili doppi in Prima cassa”: the pairs are **grouped by transaction** (same code
  or same wording/amount) with one block per group, the copy to delete is marked and can be deleted
  with one click, and a **“Cancella tutti i possibili doppi”** button removes one copy per pair after
  an explicit confirmation. The copy paired with the statement always stays (otherwise the older
  one); after the action the page re-runs the analysis on the data already read, so a row that was
  paired with a deleted copy shows up as missing instead of disappearing (add-on 1.4.93).
- Bank-statement “Ignorati (N)”: the panel is **paginated** (100 per page) with the **real total** in the
  badge and a “Mostrati X–Y di N” hint, so a list longer than 500 is no longer silently truncated;
  each row now shows **when** it was ignored.
- Bank-statement “Ripristina”: the confirmation counts **only the rows actually deleted**
  (`rowCount()`) and logs just those; restoring an id that was never ignored (or already restored in
  another tab) reports it instead of showing a false “N movements restored”.
- Bank-statement “Azzera dati add-on”: the three `DELETE`s run in **one transaction** with the real
  affected counts; a failure rolls back and reports the error instead of a half-done reset with a
  success message (add-on 1.4.92).
- Bank-statement audit: movements the operator confirmed with “questo movimento è corretto” are no
  longer reported as differences — the audit honours the same accepted signatures as the verify page
  (and ignores acceptances that point to superseded movements, cleaned once by the add-on migration).
- Bank-statement duplicates: the **transaction key now includes direction and amount**, so a
  recurring SEPA/disposition code reused for a different amount is not treated as the same
  transaction (it was pairing/flagging unrelated movements).
- Bank-statement “Ignorati”: the action is now **reversible**. A dedicated **“Ignorati (N)”** panel
  (audit report and verify page) lists the excluded movements with multiple selection and
  **Ripristina** (`POST /treasury/bank-statements/verify/restore`, audit log
  `treasury.bank_statement_ledger_restored`): the row goes back to “non in estratto conto” on the
  next load without re-running the audit.
- Bank-statement add-on data: migrations clean acceptances/ignores of superseded movements, the tables
  are kept on uninstall on purpose (documented in the add-on README) and a new **“Azzera dati
  add-on”** action empties accepted/learned/ignored without touching the cash book.
- Bank-statement audit files: retention now **compresses** older runs (newest 2 plain, older ones
  `.json.gz`, up to 20 jobs → 13+ checks retained at ~10% of the disk) instead of only raising the
  number of runs; `.gz` files are read transparently.
- Bank-statement add-on: every `lib/*.php` class is now guarded with `class_exists(..., false)`
  (two package versions in the same request during an update), the add-on README documents tables,
  audit JSON format and retention, and `tests/run.php` provides offline regression checks for the
  transaction key, the declared year, the row-position notes and the one-row-one-movement rule
  (add-on 1.4.91).
- Bank-statement audit: the **“Movimenti a libro non presenti in estratto”** list is rebuilt from the
  stored statement pairings (`matched_id` per parsed row) instead of the bare `used_existing` id set.
  Movements whose pairing was never stored (matched rows are dropped from `verify_movements`) are
  listed again instead of being invisible; a ledger row is justified also by the **same transaction
  code** on any date. The list appears in the report page too and has **multiple selection** with
  **Elimina selezionati** / **Ignora definitivamente** (new `addon_bank_statement_ignored` table: the
  movement stays in the cash book and is never flagged again — e.g. the opening balance #1097).
- Bank-statement audit: **one statement row ↔ one movement globally**. A movement already paired by a
  monthly statement is not paired again by the annual one, and a statement row whose transaction code
  was already read in another PDF is reported as a notice, never as “missing” (annual 2026 vs monthly
  files: Wix 14,95 was assigned to #2068 and #903).
- Bank-statement OCR: completeness is checked **page by page** (a page read with 0 rows is a notice,
  never “ok”) and every row now always gets a **crop** (row geometry, date strip, or whole page).
  “Anomalie sugli estratti conto” and similar documents are excluded from the audit.
- Bank-statement “verifica”: server-side duplicate guard (same date/amount/sign/transaction code →
  links the existing movement instead of creating a copy), idempotency token on the submit, one
  movement can be linked to one row only, and every value read from the statement (counterparty,
  description, transaction code, notes) is saved on the movement.
- Bank-statement parser: a transaction-code line printed **above** the next dated row now belongs to
  that row, not to the previous one (the 19/12/2025 fees carried the code of the next fee: 1.085
  “diff” on 1.377 rows).
- Bank-statement audit files: retention keeps the newest 5 runs, so `audit-*.json` no longer grows by
  3+ MB per run (add-on 1.4.90).
- Bank-statement audit: duplicates are also found by **transaction code** (SEPA/disposition number,
  POS date+time+merchant, mandate) across **all dates**, and the statement pairing uses the same key:
  a copy re-entered with another date (same SEPA code) is paired/detected instead of being offered as
  a new movement.
- Bank-statement audit: the period declared by the statement now decides the year of every row. Rows
  whose year does not fit are corrected from the declared period when the month/day fit it; rows that
  remain outside the period are reported as a notice in the report and are **not** offered as missing
  (a wrong year no longer creates a movement that does not exist) (add-on 1.4.89).
- Bank-statement audit / verify: a row that already exists in the ledger is no longer offered as
  “add to the cash book” without a warning. Each missing row now lists the **similar movements
  already recorded** (same direction and amount within ten days), with **“Collega il movimento #N”**
  and an explicit question before creating a new one — this is the duplicate the operator could
  create by linking the row twice. The counterparty of a row added from a full audit is prefilled
  with its bank instead of staying empty (the audit verify session now keeps the statement’s bank).
- Bank-statement audit cache: linking a row (or deleting a ledger-only movement) now updates the
  durable audit snapshot too, so reopening the cached audit no longer shows the row as missing again
  (that is how the same movement was added twice); the “Movimenti solo in Prima cassa” list and the
  anomaly counters follow the change.
- Bank-statement audit: “Movimenti solo in Prima cassa” is now **one-to-one**. Two identical ledger
  movements (same direction and amount) can no longer both count as present in the statement, so the
  duplicated one is finally listed and can be deleted from the verify page. Cached audits are
  invalidated (parser cache 5) so the report is rebuilt with the correct list.
- Bank-statement audit: a new **“Possibili doppi in Prima cassa”** section lists ledger movements with
  the same amount and the **same description on different dates within ten days** — a duplicate
  re-entered with the wrong date is not in the statement either, so the PDF comparison could never see
  it. This scan looks inside the ledger, in the audit report and in the verify page, with a link to
  open each copy and decide which one stays. Same-day identical movements (e.g. ten membership fees)
  and monthly recurring ones are not flagged (add-on 1.4.88).
- Treasury popup (“Aggiungi a prima cassa” from the add-on): the bare dialog layout now renders the
  flash messages, so a rejected save shows its errors **inside** the popup instead of surfacing later
  on the parent page; the dialog closes only when the movement is really saved **and** linked to the
  statement row. A create rejected by validation no longer matches the old `saved=1` substring check,
  and a movement saved but not linked keeps the card open with the reason and “Riprova il
  collegamento”. The validation errors of a rejected save are mirrored above the form and never close
  the dialog; a successful link leaves a green confirmation on the page behind (“Movimento #N
  collegato alla riga…”), and stale errors from a previous attempt are cleared on success (add-on
  1.4.86).
- Login page: a POST without any session cookie (login tab left open for hours, cookies blocked) is
  logged as a warning with `reason=no_session` instead of an anomaly; the 419 page is unchanged and
  the visitor only reloads. A token that does not match an existing session keeps the anomaly entry.
- Logs: `/favicon.ico` (and the legacy `/branding/favicon`) is now served by the app, so crawlers and
  old clients no longer leave a 404 anomaly on every visit; a crash raised by an external script
  (ad-hoc cron, `php -r`) now logs its first stack frames, because the message alone did not say
  which script threw.
- Bank-statement audit: the full check no longer aborts on a statement that the **wrong bank model**
  “read” as rows without amounts (the diagnostic log said “5 importi leggibili su 47 righe” on an
  Intesa statement). The model that actually reads the amounts now wins over the one with more rows,
  a cached audit produced by the previous logic is discarded, and the diagnostic log prints the
  installed add-on version instead of “sconosciuto” (add-on 1.4.83).
- Minutes wizard: the **Data di convocazione** field no longer erases the digits while they are being
  typed (it used to rewrite its own `min`/`max` on every change and the browser emptied the control);
  the statutory notice is still enforced, and explained inline under the field.
- Minutes wizard: the **Data della seduta** may now be in the past — a minute is normally written
  after the meeting, with the date of the sitting. The “future only” rule stays for an *avviso di
  convocazione*, where a past meeting date is a typing slip.
- Minutes wizard: the step error now names the field that blocks the step (and the browser reason)
  instead of a bare “complete the required fields”, and the control is highlighted. The same message
  is shown **inline under the field while it is being filled** (and when the step opens on a value
  returned by the server), so a constraint no longer surfaces only after pressing “Next”. The
  convocation date follows the statutory notice both in the field hint and in the client validation
  window (at least N days before the meeting, only while “Convocazione regolare” is checked): the
  previous `min`/`max` pair allowed exactly the dates the server then rejected, and an irregular
  convocation is now recorded with its real date instead of failing the notice check. Closing time
  before opening time and the mandatory agenda point are reported the same way. A server-rejection
  banner is cleared at the first edit: it described the previous submission, so a corrected
  convocation date kept showing the old notice error.
- Minutes wizard: a person holding several offices is listed once in the board attendance, with the
  offices joined (“Segretario · Tesoriere”), instead of one row per office. Grouping uses fiscal code,
  then email/phone, then the full name, so homonyms stay distinct.
- Minutes wizard: the video-conference block now offers Socly (official mark), Microsoft Teams,
  Google Meet, Zoom, WhatsApp, Jitsi Meet and “Other / link” as icon cards. The chosen platform is
  saved with the minutes and printed in the PDF/summary; the link placeholder follows the selected
  provider.
- Minutes wizard: the legal seat prefilled in “Luogo” no longer repeats the province capital
  (“39100 Bolzano Bolzano” → “39100 Bolzano”). The same canonical helper is used when Settings and
  the setup wizard save the address, and when minutes, reports, org charts, enrolment forms and the
  member register read it, so existing rows are healed too.
- Minutes wizard: “Ora di apertura” now uses the standard SOCLY field chrome. The base input rule
  styled text/date/number but not `time`, so the browser rendered its native control with a
  different border, height and padding.
- Resource-busy middleware: the JSON 503 response called a `message()` method that the refactor
  removed, so every API request (for example `/api/updates/check`) crashed with “Call to undefined
  method” while another operator was running a heavy job. The localized pause message is restored
  and covered by a regression check.
- Board voting: every operator with access to “Verbali e documenti” can open the live results and
  the CSV export of a published poll; editing, closing and deleting stay limited to the poll creator
  (or a settings administrator). The list now shows the “Risultati” button for all of them instead of
  “Solo il creatore può aprire i risultati”.
- Minutes wizard: the “Tipo di verbale” cards use two columns and long descriptions wrap inside the
  card, so the text no longer spills outside the rounded border and the fourth template is no longer
  alone on its own row. Choosing another template, venue or status now clears the previous
  highlight: the server-side `is-selected` class is repainted from the checked radio. The wizard
  card is centered at a readable width, the dead right column is removed, card titles are larger and
  each template has its own icon (board, ordinary/extraordinary assembly, free minutes, convocation),
  with the last row centered instead of glued to the left.
- Bank statement import: amounts printed in separate text runs no longer lose their thousands
  (`5.933,38` was read as 933,38 and a 5.000,00 repayment as € 0,00): the leading group (`5.`,
  `2<0x19>`) is closed by the following run before the amount is accepted.
- Bank statement import: one date rule for every model — the cash-book movement is dated with the
  **operation/booking date** (data operazione / contabile), the day the bank books the movement and
  the balance actually changes; the value date (data valuta) stays on the row as information and is
  only the fallback when the statement prints no operation date. This removes the wave of false date
  anomalies caused by POS rows whose value date precedes booking. The review labels the field “Data
  movimento” and shows the bank value date underneath.
- Bank statement import: when most rows still have no amount after the first parse (a few complete
  native amounts such as balance/total lines used to skip the strip OCR), the amount column is
  OCR-read again and the result is adopted only if it reads more amounts without losing movements.
  Only complete amounts count as “native amounts”, so split runs like `18,` no longer hide the
  missing cents; the per-row OCR cap rises to 120 rows. A 0,00 placeholder printed in the unused
  amount column no longer becomes the movement (it used to show Type “Income” with amount “—” when
  the real debit amount sat just outside the template band). A statement row whose amount still
  cannot be read keeps showing “—” with a note and never marks the recorded movement as wrong.
  Audits cached before this version are not reopened (the date/amount rule changed), so the anomaly
  report is rebuilt from the PDFs.
- Bank statement import: the full “Controlla tutti gli estratti conto” now offers a downloadable
  diagnostic log (report and verify screens): add-on version, parser cache version, each document
  result and every parsed row with `importo NON LETTO` when the amount could not be read. An audit
  verify session created by an older parser version is no longer shown: the operator is sent back
  to the audit to run it again. The audit job itself now carries the parser-cache version: a job
  started before the update is closed as stale instead of mixing old rows (value dates, zero
  amounts) with the new parser. The add-on and parser versions are now printed directly in the
  statements page, the audit report and the “Movimento letto dall’estratto conto” card (`v1.4.79`),
  so a screenshot or the diagnostic log immediately shows whether the new package is actually loaded.
- Bank statement import (Intesa Sanpaolo): POS rows whose amount is split into two text runs (“14,” and
  “95” with a wide tab gap or a slightly lower baseline) are joined again, so they no longer land at
  € 0,00 and no longer produce a bogus “Mancante in Prima cassa” in the audit. The statement period
  “DAL … AL …” no longer matches the “AL” inside “DAL” (which had turned the period end into the
  start date).
- Maintenance SuperAdmin (self-lockout on upgrade): the signed credential implementation now ships in
  every edition. Releases 1.13.67–1.13.69 replaced it with a disabled stub in the public tree, so an
  instance upgrading from ≤1.13.65 lost `admin@socly.it` (reported as “invalid credentials”, with an
  already-open session stuck on `403 dashboard.view`). Now the updater refuses a package that cannot
  verify the signed credential while the instance still has a maintenance account, a revoked
  maintenance session is closed with an explicit notice, the orphan `is_system_admin` row is demoted,
  and `bin/platform-master-password.php` (`--status`, `--sign`, `--repair`) ships publicly for
  diagnosis and recovery.
- Login: a successful sign-in clears stale notices, so “Sessione scaduta” can no longer appear right
  after logging in; an expired session is closed with a brand-new session id, so its notice always
  reaches the browser that shows the login page.
- Maintenance SuperAdmin (upgrade recovery): `bin/platform-master-password.php` ships in every edition
  with read-only diagnostics (`--status`), signature re-issue for an existing password (`--sign`) and
  orphan system-admin cleanup (`--repair`). The updater refuses a release that would revoke the
  maintenance credential of the running instance, and hosted deployments keep an additional built-in
  credential outside the public tree so the owner can always sign in.
- Schema upgrades: guarded migrations that end with `SELECT 1` no longer leave an open
  cursor (HY000/2014), which could stop the migration queue on databases that already had
  the guarded columns.
- Treasury cost centre: every select shows only the preventivo of the movement year (no other
  years, no nearest-year fallback). Bulk edit filters to that year (or disables the field when
  years are mixed); options refresh when the date year changes; save remaps foreign lines.
- Gestione Controparti: “Aggrega tutti con …” actually rewrites the movements (PDO native prepares
  rejected the UPDATE because `:canonical` was bound twice).
- Update dialog: shows publish date and inline changelog highlights again (from `latest.json`),
  including on the login page, instead of only “local vs available” version numbers.
- Update dialog: shows only the first three highlights, then “e altre N — scopri su changelog”
  linking to the public CHANGELOG.
- Bank-statement “check all statements”: percent and ETA cover both PDF compare and ritagli creation,
  so the overlay no longer looks finished after the last statement while excerpts are still running.
- Bank-statement verify: “Add to cash book” opens the full Prima cassa movement form (prefilled)
  in the same zoomable dialog as edit; closing without saving asks for confirmation.
- Bank-statement “check all statements”: after comparing every PDF, the same job also creates
  missing ritagli for matched cash-book movements, with live feedback
  (“Creo ritaglio dell’estratto conto per il movimento …”).
- Bank-statement verify: “Fix all dates / amounts” now applies every open card on the server
  (instead of posting hundreds of checkboxes that PHP’s `max_input_vars` silently truncated),
  so the count cannot come back unchanged after a confirmed bulk.
- Bank-statement import: movement years follow the statement period (`DAL`/`AL`). Two-digit or
  missing years, and OCR slips such as `30.09.2026` on a Sept 2025 statement, are aligned before
  review and again on confirm so Sept/Oct lines cannot land in the wrong calendar year.
- Documents: uploading the same file under a different name reuses the original archive row (hash
  match, including legacy rows without `content_hash`). Reindex soft-deletes duplicate rows instead
  of listing the same bytes twice.

### Security

- Maintenance SuperAdmin is now a signed, per-deployment credential: Argon2id hash + Ed25519
  `PLATFORM_MASTER_SIGNATURE` bound to `APP_KEY`. The signing key never ships, installers never
  provision or expose the account, and fresh GitHub forks start with master login disabled.
- Older installs generated `PLATFORM_MASTER_PASSWORD_HASH` and showed a one-shot setup password. Current
  installs do not provision a master credential at all: they require a signed hash + signature from the
  platform owner and leave master login disabled otherwise.
- `.env` quoting for Argon2 hashes uses single quotes (escaping `$` as `\$` broke Dotenv). `chmod 0600`
  is applied after every `writeEnv`.
- Password-reset tokens are no longer written in cleartext to `app.log` when SMTP is missing.
- Demo provisioner: platform master disabled on every demo, per-demo MySQL user (not shared app DB
  credentials), `.env` mode `0600`, optional `DEMO_ALLOWED_IPS` for setup-wizard demos
  (`demo.setup_wizard_allowed_ips`). Marketing admin supports `admin.allowed_ips` /
  `SOCLY_ADMIN_ALLOWED_IPS` (covers demos wizard and all admin pages including login).
- Platform maintenance account: the shared Argon2id password hash was removed from the
  repository. Each install now stores `PLATFORM_MASTER_PASSWORD_HASH` in `.env` only. Generate or
  rotate with `php bin/platform-master-password.php`. Set `SOCLY_DISABLE_PLATFORM_MASTER=true` to
  refuse master login entirely.
- `GET /api/updates/check` no longer exposes repository URL, commit or download links to guests
  (login page still sees version availability). Guests are rate-limited per IP.
- `GET /i18n/messages` is rate-limited per IP.
- `public/_debug*` and `public/router.php` are blocked by `.htaccess`; the debug path helper is
  removed from the tree.
- Responses strip `X-Powered-By` in the security headers middleware (in addition to `public/index.php`).

### Fixed

- Automatic crash reports no longer open GitHub issues for MySQL connection/auth failures
  (misconfigured `.env`, empty password, unreachable host) or for CLI `php -r` / stdin runs.
  `Database::isConnectionException()` no longer treats every `HY000` as a connection error
  (so real SQL faults such as unbuffered-query `2014` stay distinct) and also matches the
  `ErrorException` wrappers produced by the fatal handler.
- Bank-statement import: the excerpt of every statement line is now queued and archived **after** the
  import response (newest movements first) instead of being generated inside the request with a 20 s
  cap. The old budget dropped the later rows right before the temporary folder was deleted, so the
  movements listed first in Prima cassa stayed without their crop. The run folder is kept until the
  queue is empty, and the excerpts are served by a treasury-scoped route: the treasurer role reads
  them without access to the document archive.
- Bank-statement import: the counterparty of “Bonifico da Voi disposto a favore di …” is the name that
  follows the phrase (on the same line or on the next one). The capture stops at the next statement
  line, at a reference code (`COD.`, `BIC`, `MANDATO`, `NOTE`, `CAUSALE`) and at a date, and the
  description is no longer concatenated with the raw text, so the rest of the movement is never glued
  to the name.
- Bank-statement verification: the “recorded movement” and “movement read from the statement” cards
  now carry two clearly different, still soft backgrounds, repeated on the registered/statement
  columns of the differences table. Selecting a statement value disables that card's “this movement
  is correct” button with a note, until the selected values are applied (or the selection cleared).
  Applying reads the values back with the register's own normalisation (effective counterparty, name
  order ignored; Model D line as stored) and a value that still does not stick names the field. The
  counterparty can now link, keep or drop the member link: the statement names a member → it is
  linked; a non-member counterparty → the link is removed and the free text is stored.
- Add-on licences are no longer replaced: an installation can hold several licences (one key each),
  activating a new key adds it instead of overwriting the others, every add-on stays licensed by the
  licence that actually grants it, the Add-ons page lists one row per licence (with removal) and
  packages are downloaded with the matching key.
- The “Modifica i movimenti selezionati” dialog no longer grows taller than the screen: the form scrolls
  inside the popup and the “Applica”/“Annulla” buttons stay pinned at the bottom (also on short screens).
- Installing an add-on package no longer crashes on hosts with a restrictive `open_basedir` (Plesk):
  the PHP CLI probes are silent and fall back to the shell, so a valid signed package installs instead of
  showing an error page. `php bin/report-check.php` (with `--send`) verifies the crash-report relay from
  the instance, and the error page now says when the automatic report is disabled or already sent.
- Crash and anomaly reports now always reach the socly.it **Reports** panel: the report is stored before
  talking to GitHub, so a missing token, a GitHub outage or a disabled relay no longer makes a crash
  disappear (the issue becomes a bonus, with the relay reason in the row notes). The error page also shows
  the actual message next to the reference code and tells the visitor whether the automatic report went
  out, instead of a bare code.

### Added

- “Gestione controparti”: “Filtra i movimenti” (and the counterparty name) opens the counterparty's
  movements in a dialog with a bare list inside an iframe — the counterparty page stays behind the
  popup, while “Apri in Prima cassa” opens the full filtered ledger. The movement card opens in the
  same dialog (`embed=1`) with a “back to the movements” link, so editing never replaces the window.
- Add-on updates are checked by themselves, like the app updates: the signed catalogue is refreshed at most
  hourly, a sidebar badge lists the add-ons with a newer version (“Aggiornamenti add-on: N”, name and
  version range) and links to the Add-ons page. Opening a page no longer replaces an installed add-on
  silently: updates stay visible with the “Aggiorna” button, while “Installa tutto” and the nightly
  `bin/addons-update.php` apply them; missing licensed add-ons still install automatically.
- Custom member fields can change **type** from Settings → Campi anagrafica where the key allows it (locked
  core keys keep their type): a text field holding 1/0 can become a checkbox, stored values are converted
  (1/sì/yes → checked, 0/no → empty, text dates → ISO dates) and the change applies to every member record
  and to the tablet sign-up.
- Bilanci has a “Modello D (RUNTS)” button that opens the cash report for the year.
- “Controlla aggiornamenti” and “Installa tutto” on the Add-ons page now work in place: the page does not
  reload, the outcome appears right under the buttons and the lists and the sidebar badge refresh from the
  same response.

- The treasury tab of the dashboard now carries five more charts on top of the three existing ones:
  income and expense **month by month** over the last 12 months, the **running balance** at the end
  of each month, the **liquidity per account** (cash desk, bank, … with negative wallets in red), the
  **top beneficiaries** of the expenses and the **movement status** (approved vs awaiting approval).
  They obey the widget manager like the others: move, hide, reload.
- The badge of another operator now opens **exactly the record they are working in**: the link is
  built server-side (same component flag and permission as the page, so no link when you could not
  open it anyway), travels with the heartbeat and a click (or Enter) jumps there. When no versioned
  record is open the badge opens the **screen they are on** (list, dashboard, chosen tab): the
  heartbeat now reports the current path + fragment, the query string is always stripped and the
  link is rebuilt server-side.
- The first-note list can now **edit the selection in bulk**: select the movements, press “Edit” and set
  only the fields you want — financial account, type, Model D line, cost centre, description and notes
  (with “replace the description” / “replace the notes”); anything left on “keep” stays as it is. A
  confirmation summarises what will be applied and to how many movements before overwriting them.
  Internal transfers take account, description and notes only, historical rows are never touched, and
  every row keeps its “modified by” trail.
- The ledger cost-centre filter now groups the lines by budget and section (“2026 · Personnel”) exactly
  like the “Voce del bilancio consuntivo (Modello D)” filter, so two sections repeating a wording can no
  longer be confused; the summaries keep reading “year · section · line”.
- The free-text description (“causale”) of a movement is stored **capitalised** — first letter upper
  case, the rest lower case — whatever the operator typed, so the ledger, the CSV export and the
  reports read consistently.
- Charts drop their legend as soon as it has more than three entries: a wall of colours over the plot
  is unreadable and the tooltip already names every series.
- Paid add-ons: one-off perpetual licences bound to a single installation, offline activation codes that
  work without internet, signed multi-file `.soclyaddon` packages, online and offline updates, and a
  socly.it admin area to register add-ons, upload signed packages and issue/revoke licences. Paid code
  never enters the public repository; only the verifier and the public keys are shipped with the core.
- The Add-ons page now opens with **“Add-on disponibili”**: one table that merges the licensed catalogue,
  the packages found on the server and what is already installed, with plain states (“Da installare”,
  “Aggiornamento disponibile”, “Installato, da attivare”, “Serve Socly x.y.z”, “Licenza richiesta”) and
  the matching button. Licensed add-ons keep installing and updating themselves (hourly check and nightly
  cron); offline activation codes, request codes, manual upload, drop folder and verification keys moved
  under “Opzioni avanzate”, so the page no longer talks about manifests or folders to a non-technical
  operator.

- Budgets drill down to the first note: clicking a cost-centre line in “Forecast vs actuals”, a type in
  the “not imputed” table, a year row or a top category of the statistics tab opens the ledger
  filtered on exactly the movements that compose that figure (same year, approved only), so every
  number can be checked movement by movement. The filter survives the pager, “Back” and the movement
  card; the budget page header offers the same shortcut for the whole year.
- The field held by another operator is now **locked** for you (read-only for text fields, blocked for
  selects and checkboxes, in the person's colour) until they leave it, and their **draft value** is
  shown live under the field, so you see the change as they type it. 45 seconds of silence (closed
  tab, crash) release the field; the server keeps refusing stale saves, so the lock is a courtesy,
  not the safety net.
- The “Documento” box of a movement is now behind a flag (“This movement has a document”): hidden by
  default, it opens when the operator asks for it and starts open when the record already has a
  document (type, number, date, subject, attachment, invoice payment). Turning the flag off clears
  those fields on save; the CSV import is unaffected (it does not send the flag).
- Field-level presence: while another operator is editing the same record, the field they are working
  in is outlined with the colour of their badge and labelled with their name (the heartbeat carries
  the field and is polled faster while a record is open). The “record updated” banner also lists **what
  changed** since the page was opened — field by field, old → new — so you decide whether to reload.
- First-note entries have a **Notes** field for internal annotations: the note is searchable from the
  ledger, is carried by the CSV export and re-imported with it, and never replaces the short
  description used by reports.
- The movement page now has a single **Document** box: document type, number and date are always
  shown, on incoming and outgoing entries alike (an invoice and a receipt share the same box), and
  the attachment lives with them. The “invoice payment” flag only adds the optional subject and due
  date on expenses.
- While classifying a first-note entry (type, Model D line, cost centre) Socly now looks for other
  entries with the same sign and a similar description and offers to apply the same changes: it
  lists up to three examples with date and amount, summarises what will change (“Type: … · Model D
  line: … · Cost centre: …”) and applies everything in one click (audited). Only entries **still
  without** a type, Model D line or cost centre are proposed; anything already classified is skipped
  and can never be overwritten (the update only fills empty fields). The matching is deterministic
  (keyword similarity, no external service) and never mixes opposite signs.
- Budget macro-categories can be reordered by drag & drop in the forecast grid: the numbers follow the
  new order and the change is saved by the existing autosave.
- Custom types (categories) can be renamed from the pencil next to the type select in the forecast
  grid; the taxonomy is shared, so movements and reports follow the new name. System types stay
  locked (create a new one instead).
- Recurring first-note entries: enable “Recurring entry” on a movement, choose how often (weekly,
  monthly, every 3/6 months, yearly), the day of the month, the first due date, an optional end date
  and whether the amount is fixed or variable. When due, Socly creates the entry: cash accounts are
  approved immediately, bank and card accounts stay **to approve**. Recurrences are listed in the
  first note with pause/resume and delete.
- Safe concurrent editing: every editable record now carries a row version, and a save is **refused**
  (naming who saved last and when) when another operator changed the record after you opened it.
  Nothing is overwritten silently: the form reopens with your values and an explicit “Overwrite with
  my data” / “Reload updated data” choice. While a form is open, a banner appears as soon as the
  record changes and a notice shows when a colleague is editing the same record. Wired for members,
  first-note movements and forecast budgets (the 5 s autosave stops instead of overwriting).
- Concurrent operators: every user works in their own PHP session (per-session file, no shared lock),
  and user accounts now carry a **first name / last name** or a **link to a member record** (same idea
  as association roles). A presence strip shows the initials of everyone connected with a stable
  colour per person, announces “Daniel Stimpfl just connected to Socly” for a few seconds, fades the
  dots of people idle for more than five minutes and animates the exit of those who disconnect;
  accounts without a name appear as “Unknown user”. The strip only appears when at least two people
  are online.
- Dashboard, Statistics and treasury charts: drag a card to reorder it while the three-column grid
  shows the available slots, resize it to one third, two thirds or the full row (width button or the
  bottom-right handle) and hide the cards you do not need; the layout is saved per user.
- Chart cards: copy the chart as a PNG from the bottom-right tools (clipboard when the browser allows
  it, otherwise the image is downloaded) — the export keeps the card title and a solid background.
- Bilanci: a single **Bilanci** menu entry with three tabs — **Preventivo** (forecast budgets by year),
  **Consuntivo** (RUNTS cash report, **Model D** of the Italian DM 18/04/2020: sections A–E, totals,
  cash and bank statement, optional figurative section, signature block and print/PDF, generated from
  the approved cash-book movements, each tagged with its Model D line automatically from the treasury
  category and overridable; above the **€220,000** income threshold the page states that the accrual
  statements, Models A/B/C, must be prepared manually) and **Statistiche** (planned vs actual per year,
  expense coverage, funding need, membership fees share of income, top expense and income categories).
- Budget lines can create a new treasury category on the spot (“+ New category…”), no need to fall
  back to “Other”; the label is then shared with movements, documents and deadlines.
- Budget grid autosaves 5 seconds after the last change (also when adding/removing lines), with a
  discreet status next to “Save draft” and a background flush when leaving mid-edit.

### Changed

- The **Cost centre / project** field of a movement now names the budget **section first and then the
  line** (“Spese di gestione e funzionamento · Affitto della Sede”, with the year in front when the
  line comes from another budget), so the chosen value keeps its context even when the field is
  collapsed; the full text stays available as a tooltip and the automatic imputation by category is
  unchanged.
- First-note filters are now a compact bar: search, period and type stay visible, while a **Filters**
  button (with the number of active filters) opens type, Model D line, cost centre, account, approval
  and sorting. The three classification filters include **“Not assigned”**, and “Group by category”
  is a proper toggle button instead of a loose checkbox.
- The first-note entry form is now organised into cards — amount and date, account and method,
  invoice, category and details, recurrence, counterparty, document — with a sticky action bar.
- The financial accounts section has a single “Save account changes” button instead of one save per
  row (deleting an unused account stays a per-row action).
- Approving a movement updates the balance, income and expense totals on the spot (no reload) and the
  “to approve” counter follows immediately.
- RUNTS section titles are translated in the interface; the single Model D lines keep the official
  Italian wording required by the form.
- The year-end report is no longer a separate menu item: `/rendiconto` redirects to the **Consuntivo**
  tab of the Bilanci page and the active tab is kept in the URL hash (`#bil-consuntivo`), so links and
  bookmarks keep working.
- Budget line fields are now **Expense / income type** (treasury category), **Description** (free
  text) and **Type**, with new types for associations: Expense, Capital expense, Project/activity
  expense, Income, Grant/restricted income (the type sets the accounting sign, so totals and the
  comparison with the cash book stay correct). A section is labelled **Macro-category**.

### Fixed

- Dashboard charts were broken by the cards card: its legend options read an undefined variable and the
  exception aborted the whole chart init (every later chart stayed empty, then a second pass threw
  “Canvas is already in use”). The options now come from the dataset and a re-init destroys the chart a
  canvas still owns before mounting a new one.
- The “Documento” box of a movement is really hidden when the flag is off: the block is a grid and the
  component rule was winning over the `hidden` attribute, so the fields stayed on screen (and were
  only disabled) after unticking “This movement has a document”.
- In the printed financial statement (“Piano finanziario”) each receipt is now a single line —
  **date · invoice number · amount** — instead of three or four wrapped lines with the “Numero
  fattura” wording and the counterparty, so the table stays readable (and no longer grows a tall row
  per cost centre). Under **“Pezze giustificative”** only the movements that really carry a document
  are listed (invoice/receipt number or a document type): an entry without one shows “—” instead of a
  bare date and amount.
- Field-level presence now covers **selects** too: when another operator picks an option you see the
  selection change in their colour (the field stays locked and the note shows their label). Your own
  selection comes back when they leave, and their pick is never saved by you.
- Settings → Financial accounts: the rows are aligned again — the accordion rhythm rule turned their
  forms into plain columns — and the **internal slug of each wallet** (`cash`, `carta_di_credito`) is
  no longer shown: only the name, the “active” toggle and what prevents deletion. The “new account”
  row is a proper row (name, active, button) instead of a floating block.
- Confirming an update no longer throws you back to the ledger: the card stays open with the saved
  values and the confirmation message, and the “similar movements” proposal now appears above the
  form (applying it keeps you on the card). “Back” still returns to the filtered ledger.
- The € of the amount field is centred inside the control again: it was anchored to the bottom of the
  wrapper and slid to the lower edge of the taller amount input.
- The cost centre is no longer missing on some movements: when the movement year has no budget the
  closest one is offered (labelled with its year) instead of hiding the field, and a cost centre
  already assigned from another budget stays selectable. In the movement page the “Document” box now
  comes after “Type and details”.
- The previous/next arrows of a movement now follow the order of the list you are reading: same
  filters, same search, same sort (date, description, method, amount, grouped by type) and therefore
  the same sequence of the ledger, page after page.
- The ‹ › arrows no longer disappear after an update that takes the movement out of the ledger you
  came from (a reclassification while filtering by cost centre, a date moved outside the period, a
  changed sign): when the record is not part of the filtered sequence any more, the arrows fall back
  to the whole register with the same sort instead of disabling both.
- A financial account is always shown with its name: a custom wallet (“Carta di credito”) is no
  longer displayed with its internal slug (`carta_di_credito`) in the ledger, in the superseded /
  transfer notes and in the account pickers; a legacy slug without a wallet still reads as a name.
- The ledger keeps its filters, its sort and the page when you open a movement, create a new one and
  come back: the “Back” button, the previous/next arrows, a retry after a validation error and the
  redirect after the save all return to the same filtered view (the state is handed to the “apply to
  similar” action too). Only internal `/treasury` URLs are accepted, so the parameter cannot be used
  to redirect somewhere else.
- Dates with an impossible year (0026, 0206, …) are no longer stored: the movement date, the
  document date and due date, the archive document date/expiry, the deadline date, the enrolment
  periods and the recurring series dates show the accepted range (1900 … current year + 5) and ask
  for a correction; the first-note import flags the row in the dry run, where the date can be typed
  again, and the member import reports the value in the warnings instead of writing it. The date
  check also rejects calendar days that do not exist (31 February, month 13) everywhere.
- Sorting the first note while “Group by type” is on now applies to the **whole** list, not just the
  visible page: the category is part of the database order, so pages keep the group blocks
  contiguous and the chosen column (date, description, method, amount) sorts every row of the
  register — pagination included.
- Opening “Edit movement” could show an empty form (amount, account and method blank, today's date,
  type always “income”): the page reused a stale `_old` payload left in the session by another form.
  The edit/create screens now discard foreign old input (only a retry of the same form keeps it) and
  the success path clears it, so the record's real values are always shown.
- The planned-vs-actual view showed the raw type key under each line (`rent`, `utilities`,
  `personnel`): it now shows the translated type name (also for older rows imported with foreign
  names).
- Association logo returned HTTP 500 on some installations: a controller declared `jsonResponse()`
  with a stricter visibility than the base controller (fatal error in PHP 8). The endpoint is also
  hardened now: missing file, unreadable file or a missing `fileinfo` extension return 404 instead
  of an error page.
- The presence dots no longer take space in the layout: they float over the top-right corner.
- Budget categories imported from CSV with foreign names (“rent”, “utilities”, …) are mapped to the
  canonical category, so they appear translated.
- Print enrollment form: “read the rest on the website” now links to the association website when
  configured (falling back to the installation URL).
- The members list search keeps the focus and the caret while the list filters itself: the field no
  longer “jumps away” after every keystroke.
- Long labels inside a badge now wrap in a rounded rectangle instead of turning the badge into a
  circle.
- Print enrollment form: statute and privacy texts longer than ten lines are clipped with an ellipsis
  and a “read the rest on the website <url>” line, so the sheet stays printable.
- The chart grid now packs cards densely, so a resized card sits next to its neighbours instead of
  leaving an empty column.
- The statistics map completes itself: new or changed places are geocoded automatically after a
  member save and during statistics visits, so the “run `php bin/geo-warm.php`” notice is gone
  (the command stays available as an optional bulk warm-up).
- Appointing someone to an association body no longer requires a settled membership fee: open
  balances are a treasury matter and are ignored in the org chart, both in the picker and on save.
- Budget: the CSV upload now uses the same drag-and-drop area as the other uploads, amounts keep
  the thousands separator and the currency symbol no longer overlaps the number.
- Budget: creating a second budget for a year that already has one is no longer proposed, and while
  a draft is open the page points to it (finish/approve or delete it) instead of offering a new one.
- Budget cards give the amounts more room: a single budget fills the row, the KPI columns grow with
  the card and the currency symbol never wraps onto its own line.
- Categories are now one shared taxonomy for expense notes (movements), forecast budgets and the
  year-end report: the budget grid uses the same grouped list (income / expense / financial /
  custom), a category already used by a movement or a budget line is always kept available, and
  categories are never deleted.
- Saving an org-chart appointment no longer hangs for minutes (the background geocoding used to keep
  the PHP session locked, so the next click waited for it): the deferred pass now releases the session
  first, and the save button shows “Saving…” while it ignores double clicks.
- Org chart: the member picker now shows the position a member already holds (e.g. “Mario Rossi —
  Presidente”) instead of the “member since …” note, so you never assign the same person twice by
  mistake.

## [1.5.41] - 2026-11-10

This entry covers everything published up to v1.5.41 (the automatic sync published intermediate
versions without curated notes).

### Added

- Public source-available distribution of the Socly base edition
- Installation wizard, membership core, plugins API, and multi-language UI
- Setup wizard warning when statute/privacy OCR could not read every page
- Installation guide (`docs/INSTALLATION.md`) covering Apache/Nginx, permissions, database, optional
  OCR tools, updates and troubleshooting
- Bilingual README (Italian and English accordions) and bilingual installation guide
- Setup/settings consent to send association and installation details to Socly (default on,
  revocable; demo instances excluded)
- Socly admin “Installazioni” registry with filters and full contact cards, plus a platform dashboard
  with charts (versions, languages, member ranges, components, provinces, activity)
- One-click installers for Linux (`bin/install/linux.sh`), macOS (`bin/install/macos.sh`) and Windows
  (`bin/install/windows.ps1`): environment checks, PHP/Composer/MariaDB/OCR setup, database creation,
  `.env`, migrations and local server
- Single built-in maintenance SuperAdmin (hardcoded credentials); the installer no longer asks for or
  creates a SuperAdmin, and users cannot be promoted to system administrator
- `/install` now only wires the database; the guided setup wizard is the real configuration flow, with
  a treasury step that can create custom cash accounts
- Member import from any CSV with guided column mapping, a preview of the first five rows and search
  across every row of the file; importing updates changed values instead of wiping existing data
- Server-side QR membership card rendered as SVG (MIT-licensed encoder vendored)
- Automatic reminder of the membership cards to renew for each period, with a counter that decreases
  on every renewal
- Yearly forecast budget with actuals derived from the cash book
- Two-level settings index (macro areas → sections), one section at a time
- CLI updater (`bin/update.php`) sharing the same engine as the sidebar “Install” button
- RUNTS-first onboarding step with a “fill in the fields manually” link; the fetch button stays
  visible (disabled) and pulses clearly once a code is entered

### Fixed

- RUNTS legal-text prefill now OCRs **every page** of statute and privacy PDFs (previously only the
  first page was read because `pdftoppm` names output files after the real page number)
- Statute and privacy texts are no longer truncated by page/byte caps and never contain synthetic
  “text truncated…” notes inside the official document
- Long scanned PDFs are read with no page cap in the background worker and with a larger time budget
- “Fetch RUNTS data”, “Fetch website data” and “Retry” buttons pulse smoothly when they are ready to
  be pressed; the “more content below” ↓ cue blinks smoothly (both honour reduced motion)
- Typing a RUNTS number no longer locks the name/legal fields before the lookup (required-field error)
- President-name confirmation is case-insensitive and ignores apostrophes, hyphens and spacing;
  the two confirmation inputs are no longer auto-capitalised
- German denomination field is shown only for South Tyrol associations (or when already filled)
- Member list and search: crash on search, avatars, gender/age/birthday columns, card expiry under the
  membership type, pager, column sorting and multi-row trash
- Branding: the logo refreshes immediately across the page after upload (sidebar, guest layout,
  org chart); horizontal logos are accepted and the upload outcome is shown in settings
- Import: cash book entries are dated with the payment date
- Settings: the outcome banner stays anchored when returning to a section and the “unsaved changes”
  save button actually saves
- Setup: no login form before the configuration is complete, no hangs, no silent database password
  reset and no duplicated PHP/DB stack
- OCR binaries and the PHP CLI are detected inside an `open_basedir` cage
- Legal editor fills the viewport in full screen and AI translation output is bounded
- Address lookup finds squares and “piazza” names
- Registry export no longer flags a residence that is disabled or optional in the member profile
- Member list warning (red triangle) now also flags a missing fiscal code or birth date — matching the
  registry export — even when those fields are optional in the member form
- The missing-data triangle is red and pulsing, the “Missing: …” label is translated in IT/DE/EN, the
  list shows a banner with the number of incomplete members (one click filters only those) and the
  member page offers “Fix automatically” when the fiscal code can be derived from stored data
- The incomplete-members banner is red and can fix the whole list at once (“Fix N automatically”),
  reporting how many were corrected and how many lack the data needed; values are only derived from
  stored data, never invented
- The bulk-fix button is enabled only when the derivation really succeeds (the count runs the same
  routine as the fix); otherwise it is disabled and reads “Cannot fix them automatically”
- One-click and scheduled updates now take a backup of the previous version (code archive + database
  dump), verify the new version and the migrations, and roll back automatically on failure, reporting
  version, backup path and outcome in the UI flash, the CLI and the audit log
- First-note movements generated automatically (membership payments, imports) now require manual
  approval: they are listed as “Awaiting approval” and do not affect balances, charts, budgets or
  reports until approved (one by one or in bulk); manually entered movements are approved on save
- First note: multi-select with bulk approve and delete, like the member list
- First note: pagination (50 rows per page, search/filters/sort preserved) and a “select all”
  checkbox on every ledger table
- First note: approval-status filter (all / awaiting approval / approved)
- In-app update works out of the box on git checkouts: the sidebar shows **Update** (with confirmation)
  instead of “Download” and runs the whole procedure — backup of code and database, pull, migrations,
  verification and automatic rollback on failure; the update is refused when the database backup
  cannot be taken, and `UPDATE_DISABLED=true` turns it off explicitly
- Approving a single movement or a bulk selection no longer reloads the page: rows update in place and
  filters, page and scroll position are preserved
- Membership card: larger QR, watermark anchored to the top-left corner, gender + birth month/year
  under the name, membership type as large as the card number, member-since and expiry dates
- Member edit: consent rows (photo release, newsletter, phone notices) render as one full-width line
  with the checkbox on the left and a readable label
- Org chart: the member picker lists every member (eligible ones first) with a “not active” /
  “fee outstanding” suffix, instead of hiding members whose fee is unpaid
- Org chart: a checkbox declares that the association has no control body — the auditor/ombudsman
  roles and the “incomplete configuration” reminder disappear
- Dashboard: KPIs turn red/orange when expired memberships, suspended members or unpaid fees are
  above zero
- Dashboard chart: income still awaiting approval is drawn as a grey translucent segment (chart only,
  never in balances or totals)
- Member list: the payment badge now shows when and how much was paid last
  (`Paid (50.00 € on 09/11/2026)`); the “Balance due” column became **Standing**, flagging the
  outstanding balance, a credit, an expired card or “all good”
- Member page: previous/next arrows to walk through the members without going back to the list
- Membership card on the member page: association name, person name and card number are noticeably
  larger
- Wording (IT): payment states now read **Saldato / Parzialmente saldato / Da saldare / Non saldato**
  instead of “Pagato / Parziale / Da pagare / Non pagato”; “Importo pagato” became “Totale versato”
- Update check: when `git fetch` fails on a git checkout (typically the web server has no SSH key for
  the private remote) the instance no longer claims to be up to date — it falls back to the public
  `latest.json` and reports the newer release, with a hint to update from the command line
- Update check: the cached snapshot is invalidated when the installed version differs from the one it
  was taken on
- Updates: optional `UPDATE_SSH_KEY` lets the PHP user read a deploy key; `GIT_TERMINAL_PROMPT=0` and
  `BatchMode=yes` stop a web request from hanging on a credential prompt
- Updates: `php bin/update.php --apply --force` applies the remote branch even when the check reports
  “nothing to do” (recovery for an instance stuck on an older release)
- Dashboard (members tab): new **Card distribution** doughnut (active / expired / revoked) plus a
  **Detailed statistics** button
- New **Statistics** page (`/statistics`, last entry of the sidebar menu): KPI row (members, active
  members, cards issued, active cards, expiring soon, collected, members owing, settled share) and
  four tabs — Demographics (gender, age bands, e-mail provider, cities, language), Sign-ups
  (24-month trend, seasons, weekday, top-10 months table), Cards (status, type, year) and Financial
  (12-month collections, by method, by reason). Every chart is a bar or a doughnut built from real
  data; events, attendance and feedback are not offered because the product stores no such data
- Statistics: **Cities of residence** is now a map — Italy outline generated from Natural Earth
  (public domain) with proportional bubbles and distance clustering; unknown cities are geocoded once
  and cached (`storage/cache/geo_city_coords.json`), with the top cities listed under the map
- Statistics map: uses the **city of residence**, falling back to the **place of birth** (the field
  that feeds the fiscal code) for members without it; countries are grouped under “Abroad”, and
  `php bin/geo-warm.php` pre-computes every coordinate so the map is complete and works offline
- **Fix**: the in-app update could never finish — the post-merge verification compared the version
  from the in-memory config (built before the merge) with itself and always rolled back with
  `verify_version_unchanged`. The version is now read from the `VERSION` file on disk
  (`clearstatcache` included) and the running config is realigned via `App::setConfigValue()`
- Update safety: success is verified by the **commit SHA** as well (a fast-forward that does not bump
  `VERSION` is still an update), the schema check runs **before** the migrations, and the database
  dump is re-imported on rollback **only when migrations were actually applied** — so a failed
  verification no longer does a full `DROP/CREATE` re-import on a live database
- Update: opcache is flushed after the merge (`opcache.validate_timestamps=0` servers pick up the new
  code immediately), and `UPDATE_ENABLED=false` now really disables the updater (empty = auto-detect)
- Update: live progress overlay (backup → download → merge → migrate → verify), polled from
  `/api/updates/progress`, and `set_time_limit(0)` so the request cannot time out mid-update
- Statistics: age bands follow the reference report (largest band first, share printed above each
  bar); e-mail providers and preferred language removed
- Statistics: the sign-ups chart now covers the **whole period** instead of the last 24 months, and
  seasons show their share
- The registry PDF hides the fiscal code, birth and residence columns when those profile fields are
  disabled
- The registry PDF prints the membership-card QR next to the card number when the card stores one
- Dashboard charts count new members by registration date (`admitted_at`, falling back to
  `created_at`): imported members no longer pile up in the import month
- Payments can be recorded with their real date (new “payment date” field, default today); charts and
  the first note use that date
- Dashboard collections chart stacks each month by payment account (cash / bank / other) with
  distinct colours; the tooltip also shows the month total
- Fixed a crash (fatal error page) on every member page: the service binding was missing the new
  database dependency
- Import/export/download actions use bare 80%-opacity icons with tooltips everywhere (member list,
  organisation chart exports, budget report, documents, import error report)
- Anonymous telemetry counters pointed at non-existent table/column names and always reported zero

### Changed

- Fresh installations start with only **Cassa contanti** and **Banca** active; postal, PayPal,
  prepaid card and “other” remain available but disabled until enabled during setup or in settings.
- Legal texts are stored with a generous 400 000-character cap per locale and partial OCR is surfaced
  as a warning instead of silently shortening the document
- Texts cut by the previous OCR build are refreshed automatically on the next RUNTS lookup
- Anonymous telemetry now includes exact member/user counts, plugins and PHP/database versions
- Installation cards are refreshed on consent save, settings changes, update checks/installs, daily
  and immediately when the installed version changes
- Public showcase consent was removed from the wizard and the admin panel (existing data is retained)
- Trial/showcase instances detect new releases without running the guided setup, and the login footer
  always shows the installed version plus the update notice
- Long configuration pages were split into macro areas with one section open at a time
- Member detail page shows the filled membership card (same artwork as the wizard preview) under the
  sidebar panel
- Membership card shows the QR code in the top-right corner when the card has one (detail page and
  edit preview); the card in the member sidebar is full width with larger photo, name, number, type
  and QR, so the content fills the badge like a real membership card
- Sidebar card is capped at 200px height (no aspect-ratio) on wide screens, the QR is larger, the
  gender avatar is shown when there is no photo, and the physical card code appears when it differs
  from the member number
- Member edit: “Save” is available on every wizard step and “Back” on the first step leaves the
  wizard, so a single change no longer requires walking through all steps; the card preview sits
  under the photo block
- Member types editor: the annual fee, its € suffix and the “Active” checkbox share one compact row
  (no more € detached from the amount and no full-width checkbox box)
- CSV import remembers the choices made for the same file layout (register in first note / treasury,
  payment method, update strategy, duplicate policy) and proposes them again on the next import
- CSV import is idempotent: one imported payment per member, updated when amount, date or method
  change instead of being duplicated; the first-note movement is created only when missing and
  realigned when the payment changes
- One placeholder avatar per gender, shared by the member page, the photo field and the membership
  card preview (the card and the detail page no longer draw their own silhouettes)
- Member list actions: import and export are icon buttons, “Registry” sits after the primary actions

## [1.0.0] - 2026-08-15

### Added

- Initial public release synchronized from the Socly product line
- Free self-hosted base edition under the Socly Source-Available License
