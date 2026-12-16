// Logo der zentralen Oberfläche direkt mit der Ticketliste verknüpfen.
(() => {
  function linkTickets() {
    for (const link of document.querySelectorAll('body.central a.navbar-brand[accesskey="1"]:has(.glpi-logo)')) {
      const url = new URL(link.href);
      if (url.origin !== location.origin || !url.pathname.endsWith('/front/central.php')) continue;
      link.href = url.pathname.replace(/central\.php$/, 'ticket.php');
      link.title = 'Tickets';
      link.setAttribute('aria-label', 'Tickets');
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', linkTickets, {once: true});
  } else {
    linkTickets();
  }
})();
