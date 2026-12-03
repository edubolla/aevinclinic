/* Aevin Clinic: acordeão de tratamentos e seleção de unidade (JS puro, sem dependências). */
(function () {
  "use strict";

  var year = document.getElementById("year");
  if (year) year.textContent = String(new Date().getFullYear());

  document.querySelectorAll("[data-accordion]").forEach(function (accordion) {
    accordion.querySelectorAll(".acc-trigger").forEach(function (trigger) {
      trigger.addEventListener("click", function () {
        var item = trigger.closest(".acc-item");
        if (!item) return;
        var willOpen = !item.classList.contains("is-open");

        accordion.querySelectorAll(".acc-item").forEach(function (other) {
          other.classList.remove("is-open");
          var btn = other.querySelector(".acc-trigger");
          if (btn) btn.setAttribute("aria-expanded", "false");
        });

        if (willOpen) {
          item.classList.add("is-open");
          trigger.setAttribute("aria-expanded", "true");
        }
      });
    });
  });

  var dialog = document.getElementById("contato-dialog");
  if (!dialog) return;

  var subject = dialog.querySelector("[data-subject]");
  var options = dialog.querySelectorAll("a[data-phone]");
  var DEFAULT_MESSAGE = "agendar uma avaliação";

  // A mensagem sempre diz para qual unidade a pessoa está escrevendo.
  function buildLink(phone, message, unitName) {
    var text =
      "Olá, vim pelo site e gostaria de " +
      message.replace(/\.+$/, "") +
      " na unidade " +
      unitName +
      ".";
    return "https://wa.me/" + phone + "?text=" + encodeURIComponent(text);
  }

  function openDialog(trigger) {
    var message = trigger.getAttribute("data-message") || DEFAULT_MESSAGE;
    var topic = trigger.getAttribute("data-topic") || "";

    options.forEach(function (option) {
      option.href = buildLink(
        option.getAttribute("data-phone"),
        message,
        option.getAttribute("data-unit-name")
      );
    });

    subject.textContent = topic ? "Assunto: " + topic : "";
    subject.hidden = !topic;

    if (typeof dialog.showModal === "function") {
      dialog.showModal();
    } else {
      dialog.setAttribute("open", "");
    }
  }

  function closeDialog() {
    if (typeof dialog.close === "function") {
      dialog.close();
    } else {
      dialog.removeAttribute("open");
    }
  }

  document.addEventListener("click", function (event) {
    var trigger = event.target.closest("[data-contact]");
    if (trigger) {
      event.preventDefault();
      openDialog(trigger);
      return;
    }

    // O fundo escurecido é o próprio <dialog>, que não tem padding.
    if (event.target.closest("[data-close]") || event.target === dialog) {
      closeDialog();
    }
  });

  // O WhatsApp abre em outra aba e o lightbox fecha.
  options.forEach(function (option) {
    option.addEventListener("click", function () {
      setTimeout(closeDialog, 0);
    });
  });
})();
