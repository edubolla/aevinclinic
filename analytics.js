(function () {
  "use strict";

  // Só mede no domínio oficial: testes locais e a prévia na Vercel não sujam o GA4.
  if (!/^(www\.)?aevinclinic\.com\.br$/i.test(window.location.hostname)) return;

  var measurementId = "G-3YWJG0LV81";
  var body = document.body;
  var pageType = body.dataset.pageType || "unknown";
  var unit = body.dataset.unit || "geral";
  var allowedUtmKeys = [
    "utm_source",
    "utm_medium",
    "utm_campaign",
    "utm_term",
    "utm_content",
    "gclid",
  ];

  window.dataLayer = window.dataLayer || [];
  window.gtag =
    window.gtag ||
    function () {
      window.dataLayer.push(arguments);
    };

  window.gtag("js", new Date());
  window.gtag("config", measurementId, {
    page_type: pageType,
    unit: unit,
    send_page_view: true,
  });

  var tag = document.createElement("script");
  tag.async = true;
  tag.src = "https://www.googletagmanager.com/gtag/js?id=" + measurementId;
  document.head.appendChild(tag);

  function captureAttribution() {
    var params = new URLSearchParams(window.location.search);
    var attribution = {};

    allowedUtmKeys.forEach(function (key) {
      var value = params.get(key);
      if (value) attribution[key] = value.slice(0, 100);
    });

    if (Object.keys(attribution).length) {
      try {
        sessionStorage.setItem("aevin_attribution", JSON.stringify(attribution));
      } catch (_) {
        // Analytics must never interfere with site navigation.
      }
    }
  }

  function getAttribution() {
    try {
      return JSON.parse(sessionStorage.getItem("aevin_attribution") || "{}");
    } catch (_) {
      return {};
    }
  }

  function sendEvent(name, parameters) {
    window.gtag(
      "event",
      name,
      Object.assign(
        {
          page_type: pageType,
          unit: unit,
          page_path: window.location.pathname,
        },
        getAttribution(),
        parameters || {}
      )
    );
  }

  function normalizeText(value) {
    return (value || "").replace(/\s+/g, " ").trim().slice(0, 100);
  }

  function ctaPosition(link) {
    if (link.classList.contains("wa-float")) return "floating";
    if (link.classList.contains("header-cta")) return "header";
    if (link.classList.contains("treatment-link")) return "treatment_card";
    if (link.closest(".final-cta")) return "final_cta";
    if (link.closest(".hero")) return "hero";
    if (link.closest(".social-row")) return "quick_icon";
    if (link.closest(".site-footer, .footer")) return "footer";
    if (link.closest(".links")) return "main_links";
    if (link.closest(".unit")) return "unit_card";
    return "content";
  }

  function treatmentContext(link) {
    var card = link.closest(".treatment-card");
    var item = link.closest(".acc-item");
    var title = card && card.querySelector("h3");
    var category = item && item.querySelector(".acc-trigger span");

    return {
      treatment: normalizeText(title && title.textContent),
      treatment_category: normalizeText(category && category.textContent),
    };
  }

  // Origem do último botão de contato: acompanha a escolha feita no lightbox.
  var contactOrigin = null;

  function unitOf(element) {
    var scope = element.closest("[data-unit]");
    return (scope && scope.dataset.unit) || unit;
  }

  function classifyLink(link) {
    var href = link.getAttribute("href") || "";
    var absoluteHref = link.href || href;
    var label = normalizeText(link.getAttribute("aria-label") || link.textContent);
    var parameters = {
      unit: unitOf(link),
      link_url: absoluteHref,
      link_text: label,
      cta_position: ctaPosition(link),
    };

    if (/wa\.me\//i.test(absoluteHref)) {
      var fromDialog = Boolean(link.closest("#contato-dialog"));
      Object.assign(
        parameters,
        fromDialog && contactOrigin ? contactOrigin : treatmentContext(link)
      );

      if (fromDialog) {
        sendEvent(
          "select_city",
          Object.assign({ selected_unit: parameters.unit }, parameters)
        );
      }

      sendEvent("click_whatsapp", parameters);

      if (parameters.treatment) {
        sendEvent("select_treatment", parameters);
      }
      return;
    }

    if (/^tel:/i.test(href)) {
      sendEvent("click_phone", parameters);
      return;
    }

    if (/google\.[^/]+\/maps|maps\.app\.goo\.gl/i.test(absoluteHref)) {
      sendEvent("click_map", parameters);
      return;
    }

    if (/instagram\.com/i.test(absoluteHref)) {
      sendEvent("click_instagram", parameters);
      return;
    }

    if (pageType === "hub" && href === "/") {
      sendEvent("click_full_site", parameters);
    }
  }

  captureAttribution();

  document.addEventListener("click", function (event) {
    var contact = event.target.closest("[data-contact]");
    if (contact) {
      contactOrigin = Object.assign(
        { cta_position: ctaPosition(contact) },
        treatmentContext(contact)
      );
      sendEvent("open_contact", contactOrigin);
    }

    var link = event.target.closest("a");
    if (link) classifyLink(link);

    var trigger = event.target.closest(".acc-trigger");
    if (trigger) {
      sendEvent("open_treatment_category", {
        treatment_category: normalizeText(
          (trigger.querySelector("span") || {}).textContent
        ),
        action: trigger.getAttribute("aria-expanded") === "true" ? "open" : "close",
      });
    }
  });

  var treatments = document.getElementById("tratamentos");
  if (treatments && "IntersectionObserver" in window) {
    var viewed = false;
    var observer = new IntersectionObserver(
      function (entries) {
        if (!viewed && entries[0] && entries[0].isIntersecting) {
          viewed = true;
          sendEvent("view_treatments", { interaction: "scroll" });
          observer.disconnect();
        }
      },
      { threshold: 0.2 }
    );
    observer.observe(treatments);
  }
})();
