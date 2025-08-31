(function () {
  "use strict";

  function $id(id) {
    return document.getElementById(id);
  }

  function delegate(container, selector, event, handler) {
    container.addEventListener(event, function (e) {
      var el = e.target;
      while (el && el !== container) {
        if (el.matches(selector)) {
          handler.call(el, e);
          return;
        }
        el = el.parentElement;
      }
    });
  }

  var form = $id("wans-note-form");
  var notesList = $id("wans-notes-list");
  var statusEl = $id("wans-status");
  var cancelBtn = $id("wans-cancel");

  if (!form) return;

  function setStatus(msg, isError) {
    if (!statusEl) return;
    statusEl.textContent = msg;
    statusEl.style.color = isError ? "#b00" : "#2b7a2b";
  }

  function clearForm() {
    $id("wans-note-id").value = "";
    $id("wans-note-title").value = "";
    $id("wans-note-content").value = "";
    cancelBtn.style.display = "none";
    $id("wans-create").textContent = "Add Note";
  }

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var id = $id("wans-note-id").value;
    var title = $id("wans-note-title").value;
    var content = $id("wans-note-content").value;

    setStatus("Saving...", false);

    var data = new URLSearchParams();
    data.append("_wpnonce", wansData.nonce);

    if (id) {
      data.append("action", "wans_update_note");
      data.append("note_id", id);
    } else {
      data.append("action", "wans_create_note");
    }

    data.append("title", title);
    data.append("content", content);

    fetch(wansData.ajax_url, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
      },
      body: data.toString(),
    })
      .then(function (r) {
        return r.json();
      })
      .then(function (json) {
        if (json && json.success) {
          setStatus(
            json.data && json.data.message ? json.data.message : "Saved",
            false
          );
          // simple refresh of the notes list: reload the widget area
          location.reload();
        } else {
          setStatus(
            json && json.data && json.data.message
              ? json.data.message
              : "Error",
            true
          );
        }
      })
      .catch(function () {
        setStatus("Network error", true);
      });
  });

  if (cancelBtn) {
    cancelBtn.addEventListener("click", function () {
      clearForm();
    });
  }

  if (notesList) {
    delegate(notesList, ".wans-edit-note", "click", function (e) {
      e.preventDefault();
      var id = this.getAttribute("data-id");
      if (!id) return;

      // fetch note content via AJAX (or read from DOM)
      // We'll fetch full content with admin-ajax
      var data = new URLSearchParams();
      data.append("action", "wans_get_note");
      data.append("note_id", id);
      data.append("_wpnonce", wansData.nonce);

      fetch(wansData.ajax_url, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body: data.toString(),
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (json) {
          if (json && json.success && json.data) {
            $id("wans-note-id").value = json.data.id;
            $id("wans-note-title").value = json.data.title || "";
            $id("wans-note-content").value = json.data.content || "";
            cancelBtn.style.display = "";
            $id("wans-create").textContent = "Update Note";
            setStatus("", false);
          } else {
            setStatus(
              json && json.data && json.data.message
                ? json.data.message
                : "Could not load note",
              true
            );
          }
        })
        .catch(function () {
          setStatus("Network error", true);
        });
    });

    delegate(notesList, ".wans-delete-note", "click", function (e) {
      e.preventDefault();
      var id = this.getAttribute("data-id");
      if (!id) return;
      if (!confirm("Delete this note?")) return;

      var data = new URLSearchParams();
      data.append("action", "wans_delete_note");
      data.append("note_id", id);
      data.append("_wpnonce", wansData.nonce);

      fetch(wansData.ajax_url, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body: data.toString(),
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (json) {
          if (json && json.success) {
            setStatus(
              json.data && json.data.message ? json.data.message : "Deleted",
              false
            );
            location.reload();
          } else {
            setStatus(
              json && json.data && json.data.message
                ? json.data.message
                : "Could not delete",
              true
            );
          }
        })
        .catch(function () {
          setStatus("Network error", true);
        });
    });
  }
})();
