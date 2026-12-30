// Prototyp v2 / v2.1 – zweites Layout. Läuft im Browser, ohne Server.
(function () {
  var P = window.PLAKATE;
  var sprache = localStorage.getItem('gpb-sprache') || 'de';
  var T = {
    de: { hell: 'Hell', dunkel: 'Dunkel', auto: 'Auto', anzeige: 'Anzeige', ueber: 'Über', einsenden: 'Einsenden', schliessen: 'Schließen', liste: 'Liste', impressum: 'Impressum', datenschutz: 'Datenschutz',
          plakat: 'Plakat', gestaltung: 'Gestaltung', unbekannt: 'unbekannt. Weißt du, wer es gestaltet hat?', kiez: 'Kiez',
          fotografiert: 'Fotografiert', uebersicht: 'Übersicht', tags: 'Tags', zurueck: '← Zurück', vor: 'Nächstes →',
          serie: 'Serie', motive: 'Motive', motiv: 'Motiv', vorheriges: 'Vorheriges Motiv', naechstes: 'Nächstes Motiv', zuminhalt: 'Zum Inhalt' },
    en: { hell: 'Light', dunkel: 'Dark', auto: 'Auto', anzeige: 'View', ueber: 'About', einsenden: 'Submit', schliessen: 'Close', liste: 'List', impressum: 'Imprint', datenschutz: 'Privacy',
          plakat: 'Poster', gestaltung: 'Design', unbekannt: 'unknown. Do you know who designed it?', kiez: 'Kiez',
          fotografiert: 'Photographed', uebersicht: 'Overview', tags: 'Tags', zurueck: '← Back', vor: 'Next →',
          serie: 'Series', motive: 'motifs', motiv: 'Motif', vorheriges: 'Previous motif', naechstes: 'Next motif', zuminhalt: 'Skip to content' }
  };
  var TEXTE = {
    ueber: {
      de: '<h1>Über</h1>' +
        '<p>Plakate, die mir positiv auffallen.</p>' +
        '<p>Plakate leben gefährlich: an Hauswänden, Litfaßsäulen, Stromkästen, Bauzäunen und in Bartoiletten. Sie können überklebt, abgerissen, mitgenommen oder sonstwie verändert werden.</p>' +
        '<p>Hier bleiben sie für den geneigten Besucher zur Ansicht erhalten.</p>' +
        '<p>Die Posts sind nicht notwendigerweise eine Empfehlung für das, wofür das Plakat wirbt.</p>' +
        '<p>Wer ein Plakat gestaltet hat, steht dabei, wenn es bekannt ist. Fehlt ein Name, freut sich geileplakate.berlin über einen Hinweis.</p>' +
        '<p>Grüße gehen raus an <a href="https://www.instagram.com/geile_tiefgaragen_einfahrten/">@geile tiefgaragen einfahrten</a>. Danke für die geilen Tiefgarageneinfahrten und einen vortrefflichen Namen.</p>',
      en: '<h1>About</h1>' +
        '<p>Posters that catch my eye, in a good way.</p>' +
        '<p>Posters live dangerously: on house walls, advertising pillars, utility boxes, construction fences and in bar toilets. They get pasted over, torn down, taken home or changed in some other way.</p>' +
        '<p>Here they stay on view for the discerning visitor.</p>' +
        '<p>A post is not necessarily an endorsement of whatever the poster promotes.</p>' +
        '<p>Designers are credited where known. If a name is missing, geileplakate.berlin is happy to get a tip.</p>' +
        '<p>Shout-out to <a href="https://www.instagram.com/geile_tiefgaragen_einfahrten/">@geile tiefgaragen einfahrten</a>. Thanks for the geile underground car park entrances and a splendid name.</p>'
    },
    beta: {
      de: '<h1>Beta</h1><p>geileplakate.berlin ist noch im Aufbau. Bis zum offiziellen Start kommen zweimal pro Woche neue Plakate dazu, und manches sieht noch nicht so aus, wie es bleiben soll.</p><p>Die Adressen der Plakate bleiben aber, wie sie sind. Du kannst sie also schon teilen.</p>',
      en: '<h1>Beta</h1><p>geileplakate.berlin is still being built. Until the official launch, new posters are added twice a week, and some things do not look the way they will stay.</p><p>The poster addresses will stay as they are, so feel free to share them already.</p>'
    },
    impressum: { de: '<h1>Impressum</h1><p>Platzhalter. Name und Anschrift kommen später aus den Einstellungen.</p>', en: '<h1>Imprint</h1><p>Placeholder. Name and address come from the settings later.</p>' },
    datenschutz: { de: '<h1>Datenschutz</h1><p>Platzhalter. Diese Seite setzt keine Cookies und lädt nichts von fremden Servern.</p>', en: '<h1>Privacy</h1><p>Placeholder. This site sets no cookies and loads nothing from other servers.</p>' }
  };
  // Auftraggeber kommen aus den echten Daten; fehlt einer, steht das dort.
  T.de.auftrag = 'Auftraggeber'; T.en.auftrag = 'Client';
  T.de.auftragunbekannt = 'Auftraggeber unbekannt'; T.en.auftragunbekannt = 'Client unknown';
  var auftrag = function (p) { return p.auftrag || t('auftragunbekannt'); };

  if (window.TEXTE_ECHT) { Object.keys(window.TEXTE_ECHT).forEach(function (k) { TEXTE[k] = window.TEXTE_ECHT[k]; }); }
  var drei = function (n) { return String(n).padStart(3, '0'); };
  var t = function (k) { return T[sprache][k]; };
  var $ = function (s) { return document.querySelector(s); };
  var inhalt = $('#inhalt');
  var ansichtZuletzt = 'grid';
  var ohneTags = function (s) { return s.replace(/<[^>]+>/g, ''); };

  function serieHinweis(p) { return p.motive.length > 1 ? '<span class="serie-hinweis"> · ' + t('serie') + ', ' + p.motive.length + ' ' + t('motive') + '</span>' : ''; }
  function zeile(p) { return p.titel + ' <span class="auftrag">/ ' + auftrag(p) + '</span>' + serieHinweis(p); }
  function bild(src, alt, i) {
    return '<img src="' + src + '" alt="' + alt + '" width="1350" height="1800" decoding="async" ' + (i < 3 ? 'fetchpriority="high"' : 'loading="lazy"') + ' class="lade">';
  }
  function eintrag(p, i) { return '<a href="#plakat-' + p.nr + '"><p class="zeile">' + zeile(p) + '</p>' + bild(p.bild, '', i) + '</a>'; }
  var abstand = function () { return window.MIT_KARTE ? '<div class="karte-abstand" id="karte-abstand" hidden></div>' : ''; };
  function grid() { return abstand() + '<div class="grid">' + P.map(eintrag).join('') + '</div>'; }
  function feed() { return '<div class="feed">' + P.map(eintrag).join('') + '</div>'; }
  function liste() {
    return '<div class="liste">' + P.map(function (p) {
      return '<a href="#plakat-' + p.nr + '" data-bild="' + p.bild + '"><span class="nr">' + drei(p.nr) + '</span> – ' + p.titel + '</a>';
    }).join('') + '</div>';
  }
  function plakat(nr, motiv) {
    var i = P.findIndex(function (p) { return p.nr === nr; });
    var p = P[i]; if (!p) return grid();
    var vor = P[i + 1], zur = P[i - 1];
    var n = p.motive.length, m = Math.min(Math.max(motiv || 1, 1), n);
    var schau = n > 1 ? '<div class="diashow"><button class="dia-zurueck" aria-label="' + t('vorheriges') + '">‹</button><span class="dia-zahl" aria-live="polite">' + m + ' / ' + n + '</span><button class="dia-vor" aria-label="' + t('naechstes') + '">›</button></div>' : '';
    return '<div class="plakat" data-nr="' + p.nr + '" data-motiv="' + m + '"><a class="zurueck" href="#' + ansichtZuletzt + '">← ' + t('uebersicht') + '</a>' +
      '<p class="zeile">' + zeile(p) + '</p>' +
      '<div class="dia-buehne">' + bild(p.motive[m - 1], ohneTags(p.titel) + (n > 1 ? ', ' + t('motiv') + ' ' + m : ''), 0) + '</div>' + schau +
      '<dl class="fakten">' +
      '<dt>' + t('plakat') + '</dt><dd>' + drei(p.nr) + ' – ' + p.titel + serieHinweis(p) + '</dd>' +
      '<dt>' + t('auftrag') + '</dt><dd>' + auftrag(p) + '</dd>' +
      '<dt>' + t('gestaltung') + '</dt><dd>' + (p.gestaltung || (p.tipp ? '<a href="' + p.tipp + '">' + t('unbekannt') + '</a>' : t('unbekannt'))) + '</dd>' +
      '<dt>' + t('kiez') + '</dt><dd>' + p.kiez + '</dd>' +
      '<dt>' + t('fotografiert') + '</dt><dd>' + p.datum[sprache] + '</dd>' +
      '<dt>' + t('tags') + '</dt><dd>' + p.tags[sprache].join(', ') + '</dd></dl>' +
      '<div class="weiter">' + (zur ? '<a href="#plakat-' + zur.nr + '">' + t('zurueck') + '</a>' : '') + (vor ? '<a href="#plakat-' + vor.nr + '">' + t('vor') + '</a>' : '') + '</div></div>';
  }

  // Rückweg: Ansicht und Scrollposition merken, bevor eine Textseite oder ein Plakat aufgeht
  var aktuell = null, orte = {}, rueckweg = 'grid', mitKarte = false;
  function istText(x) { return !!TEXTE[x]; }
  function seite(behalten, hNeu, ohneKarte) {
    var y = scrollY;
    var h = hNeu || location.hash.replace('#', '') || 'grid';
    var alt = aktuell; aktuell = h;
    if (alt && alt !== h && !istText(alt)) orte[alt.replace(/\/\d+$/, '')] = y;
    if (istText(h) && alt && !istText(alt)) rueckweg = alt;
    var zurueck = alt && alt !== h && (istText(alt) || /^plakat-/.test(alt)) && orte[h] !== undefined;
    var m = h.match(/^plakat-(\d+)(?:\/(\d+))?$/);
    if (h === 'feed' || h === 'grid' || h === 'liste') ansichtZuletzt = h;
    inhalt.innerHTML = m ? plakat(+m[1], +m[2]) : h === 'grid' ? grid() : h === 'liste' ? liste() : h === 'feed' ? feed() :
      TEXTE[h] ? '<div class="text text-' + h + '"><div class="text-kopf"><a class="schliessen" href="#' + rueckweg + '">' + t('schliessen') + ' ×</a></div>' + TEXTE[h][sprache] + '</div>' : grid();
    document.querySelectorAll('[data-ansicht]').forEach(function (b) { b.classList.toggle('an', b.dataset.ansicht === ansichtZuletzt); b.setAttribute('aria-pressed', String(b.dataset.ansicht === ansichtZuletzt)); });
    [['#ueber-knopf', 'ueber'], ['#beta-knopf', 'beta']].forEach(function (k) {
      $(k[0]).classList.toggle('an', h === k[1]); $(k[0]).setAttribute('href', h === k[1] ? '#' + rueckweg : '#' + k[1]);
    });
    vorschauEinrichten();
    diashowEinrichten();
    if (alt !== null && behalten !== true) inhalt.focus({ preventScroll: true });
    // Karte (nur v2.1) nur beim ersten Laden; beim Zurückkehren so, wie sie war
    if (window.MIT_KARTE && h === 'grid' && (alt === null || ((zurueck || behalten === true) && mitKarte)) && !ohneKarte) { mitKarte = true; titelkarte(); }
    else { if (h === 'grid') mitKarte = false; karteAus(); }
    var ziel = behalten === true ? y : zurueck ? orte[h] : 0;
    window.scrollTo(0, ziel);
    if (zurueck) [60, 250].forEach(function (ms) { setTimeout(function () { if (Math.abs(scrollY - ziel) > 2) { window.scrollTo(0, ziel); flug(); } }, ms); });
    leisteZeigen(true);
    flug();
  }

  // Über, Beta, Impressum, Datenschutz als Fenster über der Seite; die Seite dahinter bleibt stehen
  var modal = document.createElement('div');
  modal.className = 'modal-huelle'; modal.hidden = true;
  modal.innerHTML = '<div class="modal" role="dialog" aria-modal="true" tabindex="-1"><button class="modal-zu">×</button><div class="modal-inhalt"></div></div>';
  document.body.appendChild(modal);
  modal.addEventListener('click', function (e) { if (e.target === modal) location.hash = rueckweg; });
  modal.querySelector('.modal-zu').addEventListener('click', function () { location.hash = rueckweg; });
  function modalAuf(h) {
    modal.querySelector('.modal-inhalt').innerHTML = '<div class="text text-' + h + '">' + TEXTE[h][sprache] + '</div>';
    modal.querySelector('.modal-zu').setAttribute('aria-label', t('schliessen'));
    modal.querySelector('.modal').setAttribute('aria-label', h);
    var neu = modal.hidden; modal.hidden = false; document.body.classList.add('modal-offen');
    if (neu) { modal.querySelector('.modal').scrollTop = 0; modal.querySelector('.modal').focus({ preventScroll: true }); }
  }
  function modalZu() { modal.hidden = true; document.body.classList.remove('modal-offen'); }
  function knoepfe(h) {
    [['#ueber-knopf', 'ueber'], ['#beta-knopf', 'beta']].forEach(function (k) {
      $(k[0]).classList.toggle('an', h === k[1]); $(k[0]).setAttribute('href', h === k[1] ? '#' + rueckweg : '#' + k[1]);
    });
  }
  function zeigen(behalten) {
    var h = location.hash.replace('#', '') || 'grid', alt = aktuell;
    if (istText(h)) {
      if (alt === null) seite(false, 'grid', true);          // direkt aufgerufen: Übersicht dahinter, ohne Karte
      else if (!istText(alt)) rueckweg = alt;
      else if (behalten === true) { aktuell = rueckweg; seite(true, rueckweg); }   // Sprachwechsel: Seite dahinter neu
      aktuell = h; modalAuf(h); knoepfe(h); return;
    }
    if (alt && istText(alt)) {
      modalZu();
      if (h === rueckweg) { aktuell = h; knoepfe(h); return; }   // Schließen: Seite steht noch, Scrollposition bleibt
      aktuell = rueckweg;
    }
    seite(behalten);
  }

  function texteSetzen() {
    document.documentElement.lang = sprache;
    document.querySelectorAll('[data-t]').forEach(function (e) { e.textContent = t(e.dataset.t); });
    document.querySelectorAll('[data-sprache]').forEach(function (b) { b.classList.toggle('an', b.dataset.sprache === sprache); b.setAttribute('aria-pressed', String(b.dataset.sprache === sprache)); });
    $('.sprung').textContent = t('zuminhalt');
  }

  // Anzeige-Menü
  var menue = $('#anzeige-menue'), knopf = $('#anzeige-knopf');
  function offen() { knopf.classList.toggle('offen', !menue.hidden); knopf.setAttribute('aria-expanded', String(!menue.hidden)); }
  knopf.addEventListener('click', function (e) { e.stopPropagation(); menue.hidden = !menue.hidden; offen(); });
  document.addEventListener('click', function () { if (!menue.hidden) { menue.hidden = true; offen(); } });
  document.querySelectorAll('[data-ansicht]').forEach(function (b) { b.addEventListener('click', function () { location.hash = b.dataset.ansicht; }); });
  document.querySelectorAll('[data-sprache]').forEach(function (b) {
    b.addEventListener('click', function () { sprache = b.dataset.sprache; localStorage.setItem('gpb-sprache', sprache); texteSetzen(); zeigen(true); });
  });
  // Light or dark follows the device; a choice in the menu holds only for this page (etarak-36, 2026-12-30: nothing is stored).
  var modus = 'auto';
  function modusSetzen() {
    if (modus === 'auto') document.documentElement.removeAttribute('data-modus'); else document.documentElement.setAttribute('data-modus', modus);
    document.querySelectorAll('[data-modus-knopf]').forEach(function (b) { b.classList.toggle('an', b.dataset.modusKnopf === modus); b.setAttribute('aria-pressed', String(b.dataset.modusKnopf === modus)); });
  }
  document.querySelectorAll('[data-modus-knopf]').forEach(function (b) {
    b.addEventListener('click', function (e) { e.stopPropagation(); modus = b.dataset.modusKnopf; modusSetzen(); });
  });
  modusSetzen();
  // Breite der Textschrift zum Vergleichen: 83 % (bisher), 92 %, 100 %
  var breite = localStorage.getItem('gpb-breite2') || '100';
  function breiteSetzen() {
    if (breite === '83') document.documentElement.removeAttribute('data-breite'); else document.documentElement.setAttribute('data-breite', breite);
    document.querySelectorAll('[data-breite]').forEach(function (b) { if (b.tagName === 'BUTTON') { b.classList.toggle('an', b.dataset.breite === breite); b.setAttribute('aria-pressed', String(b.dataset.breite === breite)); } });
  }
  document.querySelectorAll('button[data-breite]').forEach(function (b) {
    b.addEventListener('click', function (e) { e.stopPropagation(); breite = b.dataset.breite; localStorage.setItem('gpb-breite2', breite); breiteSetzen(); });
  });
  breiteSetzen();

  // Tastatur: Esc schließt Menü und Textseiten, Pfeile blättern auf der Plakatseite
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (!menue.hidden) { menue.hidden = true; offen(); knopf.focus(); return; }
      if (istText(aktuell)) location.hash = rueckweg;
      return;
    }
    if (e.altKey || e.metaKey || e.ctrlKey) return;
    if (!$('.plakat') || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
    var vor = e.key === 'ArrowRight';
    if (blaettern(vor ? 1 : -1)) return;
    var ziel = null;
    document.querySelectorAll('.weiter a').forEach(function (x) { if (x.textContent === t(vor ? 'vor' : 'zurueck')) ziel = x; });
    if (ziel) location.hash = ziel.getAttribute('href');
  });

  // Diashow für Serien: Knöpfe, Pfeiltasten, Wischen; die Adresse zeigt das Motiv (#plakat-10/2)
  function blaettern(r) {
    var pl = $('.plakat'); if (!pl) return false;
    var p = P.find(function (x) { return x.nr === +pl.dataset.nr; }), n = p.motive.length, m = +pl.dataset.motiv + r;
    if (n < 2 || m < 1 || m > n) return false;
    pl.dataset.motiv = m;
    var img = pl.querySelector('.dia-buehne img');
    img.classList.remove('da'); img.src = p.motive[m - 1]; img.alt = ohneTags(p.titel) + ', ' + t('motiv') + ' ' + m;
    pl.querySelector('.dia-zahl').textContent = m + ' / ' + n;
    pl.querySelector('.dia-zurueck').disabled = m === 1; pl.querySelector('.dia-vor').disabled = m === n;
    history.replaceState(null, '', '#plakat-' + p.nr + (m > 1 ? '/' + m : ''));
    aktuell = location.hash.slice(1);
    return true;
  }
  function diashowEinrichten() {
    var pl = $('.plakat'); if (!pl || !pl.querySelector('.diashow')) return;
    var n = +pl.querySelector('.dia-zahl').textContent.split('/')[1];
    pl.querySelector('.dia-zurueck').addEventListener('click', function () { blaettern(-1); });
    pl.querySelector('.dia-vor').addEventListener('click', function () { blaettern(1); });
    pl.querySelector('.dia-zurueck').disabled = pl.dataset.motiv === '1';
    pl.querySelector('.dia-vor').disabled = +pl.dataset.motiv === n;
    var x0 = null, buehne = pl.querySelector('.dia-buehne');
    buehne.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    buehne.addEventListener('touchend', function (e) {
      if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0; x0 = null;
      if (Math.abs(dx) > 40) blaettern(dx < 0 ? 1 : -1);
    });
  }
  inhalt.addEventListener('load', function (e) { if (e.target.tagName === 'IMG') e.target.classList.add('da'); }, true);

  // Liste: kleine Vorschau folgt der Maus (nur am Rechner)
  var vorschau = $('#vorschau');
  function vorschauEinrichten() {
    vorschau.hidden = true;
    if (!matchMedia('(hover: hover)').matches) return;
    document.querySelectorAll('.liste a').forEach(function (a) {
      a.addEventListener('mouseenter', function () { vorschau.src = a.dataset.bild; vorschau.hidden = false; });
      a.addEventListener('mouseleave', function () { vorschau.hidden = true; });
      a.addEventListener('mousemove', function (e) { vorschau.style.left = e.clientX + 'px'; vorschau.style.top = e.clientY + 'px'; });
    });
  }

  // Leiste: beim Runterscrollen weg, beim Hochscrollen wieder da
  var leiste = $('#leiste'), letztesY = scrollY;
  function leisteZeigen(ja) { leiste.classList.toggle('weg', !ja); }
  addEventListener('scroll', function () {
    var y = scrollY, d = y - letztesY;
    if (Math.abs(d) > 4) {
      var oben = $('.kopf').getBoundingClientRect().bottom + y;   // solange die Leiste noch an ihrem Platz steht, nie verstecken
      if (d > 0 && y > oben + leiste.offsetHeight && menue.hidden) leisteZeigen(false);
      else if (d < 0) leisteZeigen(true);
      letztesY = y;
    }
    requestAnimationFrame(flug);
  }, { passive: true });
  leiste.addEventListener('focusin', function () { leisteZeigen(true); });

  // Titelkarte (nur v2.1): Wörter fliegen beim Scrollen in den Namen oben links
  var karte = $('#karte'), blatt = $('#karte-blatt'), woerter = [].slice.call(document.querySelectorAll('.karte-wort'));
  var laeuft = false;
  function karteAus() { laeuft = false; karte.hidden = true; document.body.classList.remove('karte-laeuft'); }
  function titelkarte() {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return karteAus();
    $('#karte-abstand').hidden = false;
    karte.hidden = false; laeuft = true; document.body.classList.add('karte-laeuft');
    woerter.forEach(function (w) { w.style.transform = ''; });
    masse(); flug();
  }
  function flug() {
    if (!laeuft) return;
    var weg = innerHeight * 0.6;
    var p = Math.min(1, Math.max(0, scrollY / weg));
    var e = p < .5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2;
    woerter.forEach(function (w) {
      w.style.transform = '';
      var a = w.getBoundingClientRect(), zEl = document.getElementById(w.dataset.ziel), z = zEl.getBoundingClientRect();
      var s = parseFloat(getComputedStyle(zEl).fontSize) / parseFloat(getComputedStyle(w).fontSize);
      var dx = (z.left - a.left) * e, dy = (z.top - a.top + (z.height - a.height * s) / 2) * e, sk = 1 + (s - 1) * e;
      w.style.transform = 'translate(' + dx + 'px,' + dy + 'px) scale(' + sk + ')';
    });
    karte.style.setProperty('--deck', 1 - Math.max(0, (e - .4) / .6));
    var fertig = p >= 1;
    document.body.classList.toggle('karte-laeuft', !fertig);
    karte.style.visibility = fertig ? 'hidden' : '';
  }
  function masse() {
    var innen = blatt.clientWidth * 0.8, breit = 0;
    woerter.forEach(function (w) { w.style.transform = ''; w.style.fontSize = '100px'; breit = Math.max(breit, w.scrollWidth); w.style.fontSize = ''; });
    if (breit) document.documentElement.style.setProperty('--karte-schrift', (100 * innen / breit) + 'px');
  }
  document.fonts.ready.then(function () { if (laeuft) { masse(); flug(); } });
  addEventListener('resize', function () { if (laeuft) { masse(); flug(); } });
  addEventListener('hashchange', zeigen);

  texteSetzen();
  zeigen();
})();
