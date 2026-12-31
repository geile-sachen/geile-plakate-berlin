// Prototyp v1.19 – alles läuft im Browser, ohne Server.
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
  // About, Beta, imprint and privacy come from the server (window.TEXTE_ECHT).
  var TEXTE = {};

  if (window.TEXTE_ECHT) { Object.keys(window.TEXTE_ECHT).forEach(function (k) { TEXTE[k] = window.TEXTE_ECHT[k]; }); }
  var drei = function (n) { return String(n).padStart(3, '0'); };
  var t = function (k) { return T[sprache][k]; };
  var $ = function (s) { return document.querySelector(s); };
  var inhalt = $('#inhalt');
  var ansichtZuletzt = 'grid';

  // A series is marked by an icon on its image (Material Symbols "filter_none"), not by text (etarak-36, 2026-12-30)
  function serieHinweis() { return ''; }
  function serieIcon(p) { return p.motive.length > 1 ? '<span class="serie-icon" role="img" aria-label="' + t('serie') + ', ' + p.motive.length + ' ' + t('motive') + '"><svg aria-hidden="true" viewBox="0 -960 960 960"><path d="M260-200q-24 0-42-18t-18-42v-560q0-24 18-42t42-18h560q24 0 42 18t18 42v560q0 24-18 42t-42 18H260ZM140-80q-24 0-42-18t-18-42v-620h60v620h620v60H140Z"/></svg></span>' : ''; }
  function bildSerie(p, i) { return '<span class="bild-rahmen">' + bild(p.bild, '', i) + serieIcon(p) + '</span>'; }
  function zeile(p) { return t('plakat') + ' ' + drei(p.nr) + ' – ' + p.titel + serieHinweis(p); }
  // Bilder laden erst, wenn sie in Sichtweite kommen, und blenden weich ein
  function bild(src, alt, i) {
    return '<img src="' + src + '" alt="' + alt + '" width="1350" height="1800" decoding="async" ' + (i < 3 ? 'fetchpriority="high"' : 'loading="lazy"') + ' class="lade">';
  }

  function feed() {
    return '<div class="karte-abstand" id="karte-abstand" hidden></div><div class="feed">' + P.map(function (p) {
      return '<figure class="feed-eintrag"><a href="#plakat-' + p.nr + '">' + bildSerie(p, P.indexOf(p)) + '<figcaption class="feed-zeile">' + zeile(p) + '</figcaption></a></figure>';
    }).join('') + '</div>';
  }
  function grid() {
    return '<div class="karte-abstand" id="karte-abstand" hidden></div><div class="grid">' + P.map(function (p) {
      return '<a href="#plakat-' + p.nr + '">' + bildSerie(p, P.indexOf(p)) + '<div class="feed-zeile">' + drei(p.nr) + ' – ' + p.titel + serieHinweis(p) + '</div></a>';
    }).join('') + '</div>';
  }
  function liste() {
    return '<div class="liste">' + P.map(function (p) {
      return '<a href="#plakat-' + p.nr + '" data-bild="' + p.bild + '"><span class="nr">' + drei(p.nr) + ' –</span><span class="name">' + p.titel + '</span></a>';
    }).join('') + '</div>';
  }
  function plakat(nr, motiv) {
    var i = P.findIndex(function (p) { return p.nr === nr; });
    var p = P[i]; if (!p) return feed();
    var vor = P[i + 1], zur = P[i - 1];
    var n = p.motive.length, m = Math.min(Math.max(motiv || 1, 1), n);
    var schau = n > 1 ? '<div class="diashow" aria-label="' + t('serie') + '"><button class="dia-zurueck" aria-label="' + t('vorheriges') + '">‹</button><span class="dia-zahl" aria-live="polite">' + m + ' / ' + n + '</span><button class="dia-vor" aria-label="' + t('naechstes') + '">›</button></div>' : '';
    return '<div class="plakat" data-nr="' + p.nr + '" data-motiv="' + m + '"><div class="plakat-bild"><a class="zurueck" href="#' + ansichtZuletzt + '">← ' + t('uebersicht') + '</a><div class="dia-buehne">' + bild(p.motive[m - 1], zeile(p).replace(/<[^>]+>/g, '') + (n > 1 ? ', ' + t('motiv') + ' ' + m : ''), 0) + '</div>' + schau + '</div><dl class="fakten">' +
      '<dt>' + t('plakat') + '</dt><dd>' + drei(p.nr) + ' – ' + p.titel + serieHinweis(p) + '</dd>' +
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
    if (alt && alt !== h && !istText(alt)) orte[alt] = y;
    if (istText(h) && alt && !istText(alt)) rueckweg = alt;
    var zurueck = alt && alt !== h && (istText(alt) || /^plakat-/.test(alt)) && orte[h] !== undefined;
    var m = h.match(/^plakat-(\d+)(?:\/(\d+))?$/);
    if (h === 'feed' || h === 'grid' || h === 'liste') ansichtZuletzt = h;
    inhalt.innerHTML = m ? plakat(+m[1], +m[2]) : h === 'grid' ? grid() : h === 'liste' ? liste() : h === 'feed' ? feed() : TEXTE[h] ? '<div class="text text-' + h + '"><div class="text-kopf"><a class="schliessen" href="#' + rueckweg + '">' + t('schliessen') + ' ×</a></div>' + TEXTE[h][sprache] + '</div>' : grid();
    document.querySelectorAll('[data-ansicht]').forEach(function (b) { b.classList.toggle('an', b.dataset.ansicht === ansichtZuletzt); b.setAttribute('aria-pressed', String(b.dataset.ansicht === ansichtZuletzt)); });
    $('.oben-links').classList.toggle('an', h === 'beta');
    $('.oben-links').setAttribute('href', h === 'beta' ? '#' + rueckweg : '#beta');
    $('#handy-knopf svg').innerHTML = $('[data-ansicht="' + ansichtZuletzt + '"] svg').innerHTML;
    $('.unten-links').classList.toggle('an', h === 'ueber');
    $('.unten-links').setAttribute('href', h === 'ueber' ? '#' + rueckweg : '#ueber');
    vorschauEinrichten();
    diashowEinrichten();
    requestAnimationFrame(schieben);
    if (alt !== null && behalten !== true) inhalt.focus({ preventScroll: true });   // Screenreader: neue Seite ansagen
    // Karte nur beim ersten Laden; beim Zurückkehren an dieselbe Stelle so, wie sie war
    if (h === 'grid' && (alt === null || ((zurueck || behalten === true) && mitKarte)) && !ohneKarte) { mitKarte = true; titelkarte(); }
    else { if (h === 'grid') mitKarte = false; karteAus(); }
    var ziel = behalten === true ? y : zurueck ? orte[h] : 0;
    window.scrollTo(0, ziel);
    if (zurueck) [60, 250].forEach(function (ms) { setTimeout(function () { if (Math.abs(scrollY - ziel) > 2) { window.scrollTo(0, ziel); if (laeuft) flug(); } }, ms); });
    if (laeuft) flug();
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
    $('.unten-links').classList.toggle('an', h === 'ueber');
    $('.unten-links').setAttribute('href', h === 'ueber' ? '#' + rueckweg : '#ueber');
    $('.oben-links').classList.toggle('an', h === 'beta');
    $('.oben-links').setAttribute('href', h === 'beta' ? '#' + rueckweg : '#beta');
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
  var menue = $('#anzeige-menue');
  $('#anzeige-knopf').addEventListener('click', function (e) { e.stopPropagation(); menue.hidden = !menue.hidden; offen(); });
  $('#handy-knopf').addEventListener('click', function (e) { e.stopPropagation(); menue.hidden = !menue.hidden; offen(); });
  document.addEventListener('click', function () { menue.hidden = true; offen(); });
  function offen() {
    ['#anzeige-knopf', '#handy-knopf'].forEach(function (k) { $(k).classList.toggle('offen', !menue.hidden); $(k).setAttribute('aria-expanded', String(!menue.hidden)); });
  }
  // Tastatur: Esc schließt Menü und Textseiten, Pfeile blättern auf der Plakatseite
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (!menue.hidden) { menue.hidden = true; offen(); (innerWidth <= 700 ? $('#handy-knopf') : $('#anzeige-knopf')).focus(); return; }
      if (istText(aktuell)) location.hash = rueckweg;
      return;
    }
    if (e.altKey || e.metaKey || e.ctrlKey || /INPUT|TEXTAREA/.test(document.activeElement.tagName)) return;
    var pl = $('.plakat'); if (!pl || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
    var vor = e.key === 'ArrowRight';
    if (blaettern(vor ? 1 : -1)) return;
    var a = document.querySelectorAll('.weiter a'), ziel = null;
    a.forEach(function (x) { if (x.textContent === t(vor ? 'vor' : 'zurueck')) ziel = x; });
    if (ziel) location.hash = ziel.getAttribute('href');
  });
  // Diashow für Serien: Pfeile, Tasten, Wischen; die Adresse zeigt das Motiv (#plakat-10/2)
  function blaettern(r) {
    var pl = $('.plakat'); if (!pl) return false;
    var p = P.find(function (x) { return x.nr === +pl.dataset.nr; }), n = p.motive.length, m = +pl.dataset.motiv + r;
    if (n < 2 || m < 1 || m > n) return false;
    pl.dataset.motiv = m;
    var img = pl.querySelector('.dia-buehne img');
    img.classList.remove('da'); img.src = p.motive[m - 1];
    img.alt = zeile(p).replace(/<[^>]+>/g, '') + ', ' + t('motiv') + ' ' + m;
    pl.querySelector('.dia-zahl').textContent = m + ' / ' + n;
    pl.querySelector('.dia-zurueck').disabled = m === 1; pl.querySelector('.dia-vor').disabled = m === n;
    history.replaceState(null, '', '#plakat-' + p.nr + (m > 1 ? '/' + m : ''));
    aktuell = location.hash.slice(1);
    return true;
  }
  function diashowEinrichten() {
    var pl = $('.plakat'); if (!pl || !pl.querySelector('.diashow')) return;
    pl.querySelector('.dia-zurueck').addEventListener('click', function () { blaettern(-1); });
    pl.querySelector('.dia-vor').addEventListener('click', function () { blaettern(1); });
    pl.querySelector('.dia-zurueck').disabled = pl.dataset.motiv === '1';
    var n = +pl.querySelector('.dia-zahl').textContent.split('/')[1];
    pl.querySelector('.dia-vor').disabled = +pl.dataset.motiv === n;
    var x0 = null, buehne = pl.querySelector('.dia-buehne');
    buehne.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    buehne.addEventListener('touchend', function (e) {
      if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0; x0 = null;
      if (Math.abs(dx) > 40) blaettern(dx < 0 ? 1 : -1);
    });
  }
  // weiches Einblenden geladener Bilder
  inhalt.addEventListener('load', function (e) { if (e.target.tagName === 'IMG') e.target.classList.add('da'); }, true);
  document.querySelectorAll('[data-ansicht]').forEach(function (b) {
    b.addEventListener('click', function () { location.hash = b.dataset.ansicht; });
  });
  document.querySelectorAll('[data-sprache]').forEach(function (b) {
    b.addEventListener('click', function () { sprache = b.dataset.sprache; localStorage.setItem('gpb-sprache', sprache); texteSetzen(); zeigen(true); });
  });
  // Hell / Dunkel / Auto (Auto folgt der Einstellung des Geräts)
  // Light or dark follows the device; a choice in the menu holds only for this page (etarak-36, 2026-12-30: nothing is stored).
  var modus = 'auto';
  function modusSetzen() {
    if (modus === 'auto') document.documentElement.removeAttribute('data-modus');
    else document.documentElement.setAttribute('data-modus', modus);
    document.querySelectorAll('[data-modus-knopf]').forEach(function (b) { b.classList.toggle('an', b.dataset.modusKnopf === modus); b.setAttribute('aria-pressed', String(b.dataset.modusKnopf === modus)); });
  }
  document.querySelectorAll('[data-modus-knopf]').forEach(function (b) {
    b.addEventListener('click', function (e) { e.stopPropagation(); modus = b.dataset.modusKnopf; modusSetzen(); });
  });
  modusSetzen();
  $('.einsenden').addEventListener('click', function () { /* kommt später */ });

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

  // Titelkarte: Wörter fliegen beim Scrollen in den Titel oben
  var karte = $('#karte'), blatt = $('#karte-blatt'), woerter = [].slice.call(document.querySelectorAll('.karte-wort'));
  var laeuft = false;
  function karteAus() { laeuft = false; karte.hidden = true; document.body.classList.remove('karte-laeuft'); }
  function titelkarte() {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return karteAus();
    $('#karte-abstand').hidden = false;
    $('#karte-abstand').style.height = '60svh';
    karte.hidden = false; laeuft = true; document.body.classList.add('karte-laeuft');
    flugMass = null; stand = null;
    flug();
  }
  // Start and end of each word are measured once (both are fixed on screen). Where the browser
  // can tie an animation to the scroll position, it moves the words and fades the card itself
  // (keyframes built once); otherwise only the transform changes per frame, without layout.
  var flugMass = null, stand = null, flugWeg = 1;
  var blattStil = [].slice.call(document.styleSheets).find(function (x) { return x.href && /\/entwurf\/1\/style\.css/.test(x.href); });
  var zeitleiste = !!blattStil && CSS.supports('animation-timeline: scroll()');
  var SCHRITTE = 24;
  function weich(p) { return p < .5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2; } // weich rein und raus
  function deckAt(e) { return 1 - Math.max(0, (e - .4) / .6); }
  function wortAt(m, e) { return 'translate(' + m.dx * e + 'px,' + m.dy * e + 'px) scale(' + (1 + (m.s - 1) * e) + ')'; }
  function regel(name, text) {
    var alt = [].slice.call(blattStil.cssRules).findIndex(function (r) { return r.name === name || r.selectorText === name; });
    if (alt >= 0) blattStil.deleteRule(alt);
    blattStil.insertRule(text, blattStil.cssRules.length);
  }
  function vermessen() {
    woerter.forEach(function (w) { w.style.transform = ''; w.style.animation = ''; });
    flugMass = woerter.map(function (w) {
      var ziel = document.getElementById(w.dataset.ziel), a = w.getBoundingClientRect(), z = ziel.getBoundingClientRect();
      var s = parseFloat(getComputedStyle(ziel).fontSize) / parseFloat(getComputedStyle(w).fontSize);
      return { dx: z.left - a.left, dy: z.top - a.top + (z.height - a.height * s) / 2, s: s };
    });
    flugWeg = innerHeight * 0.6;
    if (!zeitleiste) return;
    var weg = flugWeg, bereich = 'animation-timeline: scroll(root); animation-range: 0px ' + weg + 'px;';
    woerter.forEach(function (w, i) {
      var bilder = [];
      for (var k = 0; k <= SCHRITTE; k++) bilder.push((k * 100 / SCHRITTE).toFixed(3) + '% { transform: ' + wortAt(flugMass[i], weich(k / SCHRITTE)) + '; }');
      regel('karte-wort-' + i, '@keyframes karte-wort-' + i + ' { ' + bilder.join(' ') + ' }');
      w.style.animation = 'karte-wort-' + i + ' linear both';
      w.style.animationTimeline = 'scroll(root)';
      w.style.animationRange = '0px ' + weg + 'px';
    });
    var deck = [];
    for (var k = 0; k <= SCHRITTE; k++) deck.push((k * 100 / SCHRITTE).toFixed(3) + '% { opacity: ' + deckAt(weich(k / SCHRITTE)).toFixed(4) + '; }');
    regel('karte-deck', '@keyframes karte-deck { ' + deck.join(' ') + ' }');
    regel('.karte.zeitleiste::before, .karte.zeitleiste .karte-blatt::before, .karte.zeitleiste .karte-blatt::after',
      '.karte.zeitleiste::before, .karte.zeitleiste .karte-blatt::before, .karte.zeitleiste .karte-blatt::after { animation: karte-deck linear both; ' + bereich + ' }');
    karte.classList.add('zeitleiste');
  }
  function flug() {
    if (!laeuft) return;
    if (!flugMass) vermessen();
    var p = Math.min(1, Math.max(0, scrollY / flugWeg)); // the same distance the timeline uses
    if (!zeitleiste) {
      var e = weich(p);
      woerter.forEach(function (w, i) { w.style.transform = wortAt(flugMass[i], e); });
      karte.style.setProperty('--deck', deckAt(e));
    }
    var fertig = p >= 1;
    if (fertig !== stand) {
      stand = fertig;
      document.body.classList.toggle('karte-laeuft', !fertig);
      karte.style.visibility = fertig ? 'hidden' : '';
    }
  }
  // Schriftgrößen ausmessen: Karte so groß, dass das längste Wort die Karte füllt;
  // Titel oben höchstens 51 px, am Handy so klein, dass er neben dem Anzeige-Icon in eine Zeile passt
  function masse() {
    var innen = blatt.clientWidth * 0.8, breit = 0;
    woerter.forEach(function (w) { w.style.transform = ''; w.style.animation = ''; w.style.fontSize = '100px'; breit = Math.max(breit, w.scrollWidth); w.style.fontSize = ''; });
    if (breit) document.documentElement.style.setProperty('--karte-schrift', (100 * innen / breit) + 'px');
    var t = $('.titel'), alt = t.style.fontSize; t.style.fontSize = '100px';
    var tb = t.scrollWidth; t.style.fontSize = alt;
    var platz = innerWidth <= 700 ? innerWidth - 2 * 20 : innerWidth - 2 * 20 - 2 * 140;
    document.documentElement.style.setProperty('--titel', Math.min(51, 100 * platz / tb) + 'px');
    flugMass = null;
    flug();
  }
  document.fonts.ready.then(masse);
  // A new height (address bar) only needs the flight path measured again, once per change
  var breiteZuletzt = innerWidth, hoeheGeplant = false;
  addEventListener('resize', function () {
    if (innerWidth !== breiteZuletzt) { breiteZuletzt = innerWidth; masse(); return; }
    if (hoeheGeplant) return;
    hoeheGeplant = true;
    requestAnimationFrame(function () { hoeheGeplant = false; flugMass = null; flug(); });
  });
  // Am Seitenende schiebt der Fuß (Impressum, Datenschutz) die festen Ecktexte nach oben
  // Nur die untere Zeile wird hochgeschoben, der Titel oben bleibt stehen
  var rahmen = [].slice.call(document.querySelectorAll('.unten-links, .unten-rechts, .unten-rechts-handy, .einsenden')), fuss = $('.fuss'), pille = $('.einsenden');
  function schieben() {
    var y = Math.max(0, innerHeight - fuss.getBoundingClientRect().top);
    rahmen.forEach(function (r) { r.style.translate = y ? '0 ' + (-y) + 'px' : ''; });
    menue.style.translate = (y && innerWidth <= 700) ? '0 ' + (-y) + 'px' : '';
  }
  var geplant = false;
  addEventListener('scroll', function () {
    if (geplant) return;
    geplant = true;
    requestAnimationFrame(function () { geplant = false; schieben(); flug(); }); // read first, then write
  }, { passive: true });
  addEventListener('resize', schieben);
  addEventListener('hashchange', zeigen);

  $('#jahr').textContent = new Date().getFullYear();   // immer das aktuelle Jahr
  texteSetzen();
  zeigen();
})();
