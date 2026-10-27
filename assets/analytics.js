// Google Analytics 4 (property "EarthPlatter", stream https://earthplatter.com).
// Every page loads Google's gtag.js and then this file (see CLAUDE.md, Analytics).
// Data is only sent from the live site, so local tests and Vercel previews aren't counted.
(function () {
  window.dataLayer = window.dataLayer || [];
  window.gtag = function () { window.dataLayer.push(arguments); };
  if (location.hostname !== 'earthplatter.com') return;

  gtag('js', new Date());
  gtag('config', 'G-5B1P791977');

  // Clicks on phone numbers, email addresses, WhatsApp links and the contact file
  // (contact page, footers, form errors, the digital card at /card).
  // contact.html sends generate_lead itself when an enquiry is sent; card.html sends share.
  document.addEventListener('click', function (e) {
    var link = e.target.closest && e.target.closest('a[href^="tel:"], a[href^="mailto:"], a[href^="https://wa.me/"], a[href$=".vcf"]');
    if (!link) return;
    var href = link.getAttribute('href');
    var name = href.indexOf('tel:') === 0 ? 'phone_click'
      : href.indexOf('mailto:') === 0 ? 'email_click'
      : href.indexOf('https://wa.me/') === 0 ? 'whatsapp_click'
      : 'save_contact';
    gtag('event', name, { link_url: href.split('?')[0] });
  });
})();
