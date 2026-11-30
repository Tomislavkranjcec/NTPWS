import { Link } from 'react-router-dom'

export default function About() {
  return (
    <div className="container section article">
      <h1>O projektu KvartFix</h1>
      <p className="lead">
        KvartFix je web-aplikacija za prijavu i praćenje komunalnih problema u gradu. Građani prijavljuju probleme
        s točnom lokacijom i fotografijama, komunalni referenti ih obrađuju, a cijeli tijek rješavanja javno je vidljiv.
      </p>

      <h2>Problem koji rješavamo</h2>
      <p>
        Prijave komunalnih problema često završe u e-mailovima i telefonskim pozivima bez povratne informacije.
        Građani ne znaju je li problem već prijavljen ni rješava li ga itko, a službe dobivaju duplikate bez lokacije.
        KvartFix povezuje građane i službe na jednom mjestu – s kartom, statusima i obavijestima.
      </p>

      <h2>Korisničke uloge</h2>
      <div className="grid grid-2">
        <div className="card pad"><h3>👀 Posjetitelj</h3><p className="muted">Pregledava objavljene vijesti, prijave, kartu i statistiku.</p></div>
        <div className="card pad"><h3>🙋 Registrirani korisnik</h3><p className="muted">Prijavljuje probleme, glasa „I mene muči”, komentira, prati prijave i upravlja profilom.</p></div>
        <div className="card pad"><h3>🛠️ Komunalni referent</h3><p className="muted">Mijenja status i prioritet prijava, dodjeljuje ih, daje službene odgovore i dodaje fotografije rješenja.</p></div>
        <div className="card pad"><h3>✍️ Urednik</h3><p className="muted">Izrađuje, uređuje i objavljuje vlastite vijesti i obavijesti.</p></div>
        <div className="card pad"><h3>🔑 Administrator</h3><p className="muted">Upravlja svim vijestima, kategorijama, prijavama, korisnicima i ulogama te vidi zapisnik aktivnosti.</p></div>
      </div>

      <h2>Zanimljive mogućnosti</h2>
      <ul>
        <li><strong>Automatska adresa</strong> – klik na kartu pretvara se u adresu preko OpenStreetMap Nominatim servisa.</li>
        <li><strong>Otkrivanje duplikata</strong> – prije slanja prikazujemo otvorene prijave iste kategorije u krugu od 150 m.</li>
        <li><strong>„I mene muči”</strong> – umjesto nove prijave podržite postojeću; broj glasova pomaže odrediti prioritet.</li>
        <li><strong>Vremenska crta statusa</strong> i obavijesti pratiteljima o svakoj promjeni.</li>
        <li><strong>Fotografije prije i poslije</strong> – referent dodaje fotografiju rješenja.</li>
        <li><strong>Javna statistika</strong> – prosječno vrijeme rješavanja po kategorijama, trendovi po mjesecima.</li>
        <li><strong>Gamifikacija</strong> – bodovi i značke za aktivne građane.</li>
        <li><strong>Anonimne prijave</strong> – ime autora skriveno je od javnosti.</li>
      </ul>

      <h2>Tehnologije</h2>
      <ul>
        <li>Backend: PHP 8.2 (vlastita MVC struktura bez frameworka), MySQL/MariaDB, PDO s pripremljenim upitima</li>
        <li>Frontend: React 19, React Router, Leaflet (karte), TipTap (uređivač teksta), Vite</li>
        <li>Vlastiti REST API (<code>/api/v1</code>) u JSON formatu, uz podršku za XML (<code>?format=xml</code>)</li>
        <li>Vanjski servis: OpenStreetMap Nominatim – geokodiranje (koordinate ↔ adresa)</li>
      </ul>

      <h2>API</h2>
      <p>
        Cijela aplikacija koristi vlastiti API. Primjer: <a href="/api/v1/vijesti?perPage=3" target="_blank" rel="noreferrer"><code>GET /api/v1/vijesti</code></a>,{' '}
        <a href="/api/v1/statistika?format=xml" target="_blank" rel="noreferrer"><code>GET /api/v1/statistika?format=xml</code></a>.
        Potpuna dokumentacija nalazi se u repozitoriju (<code>docs/API.md</code>).
      </p>
      <p><Link to="/prijave/nova" className="btn btn-primary">Prijavi problem</Link></p>
    </div>
  )
}
