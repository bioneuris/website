// Google Analytics 4 (property "EarthPlatter", stream https://earthplatter.com).
// Every page loads Google's gtag.js and then this file (see CLAUDE.md, Analytics).
// Data is only sent from the live site, so local tests and Vercel previews aren't counted.
(function () {
  window.dataLayer = window.dataLayer || [];
  window.gtag = function () { window.dataLayer.push(arguments); };
  if (location.hostname !== 'earthplatter.com') return;

  gtag('js', new Date());
  gtag('config', 'G-5B1P791977');

  // Clicks on phone numbers and email addresses (contact page, footers, form errors).
  // contact.html sends generate_lead itself when an enquiry is sent.
  document.addEventListener('click', function (e) {
    var link = e.target.closest && e.target.closest('a[href^="tel:"], a[href^="mailto:"]');
    if (!link) return;
    var href = link.getAttribute('href');
    gtag('event', href.indexOf('tel:') === 0 ? 'phone_click' : 'email_click', { link_url: href });
  });
})();
