/* Menu mobile : ouverture/fermeture du panneau latéral */
(function () {
    var burger = document.getElementById('burger');
    var voile = document.getElementById('voile-menu');
    var menu = document.getElementById('menu-principal');
    if (!burger || !menu) { return; }

    function ouvrir(etat) {
        document.body.classList.toggle('menu-ouvert', etat);
        burger.setAttribute('aria-expanded', etat ? 'true' : 'false');
        burger.setAttribute('aria-label', etat ? 'Fermer le menu' : 'Ouvrir le menu');
    }
    burger.addEventListener('click', function () { ouvrir(!document.body.classList.contains('menu-ouvert')); });
    if (voile) { voile.addEventListener('click', function () { ouvrir(false); }); }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { ouvrir(false); } });
    window.addEventListener('resize', function () { if (window.innerWidth > 860) { ouvrir(false); } });
}());
