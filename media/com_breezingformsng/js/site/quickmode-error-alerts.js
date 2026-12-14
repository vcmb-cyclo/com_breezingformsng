/* Extracted from BFQuickMode's inline headers() script (Phase 9c step 2b) -
   the bfShowErrors() display function, only loaded when the form's
   useErrorAlerts property is disabled (see ClassicRenderer::headers()).
   Depends on two globals declared inline right before this file is
   loaded: bfShowDefaultErrors (whether to render the default inline
   error block) and ff_processor.form_id (already emitted by the page
   header, before this function is ever called).

   The per-field "balloon" error prompt branch that used to run here
   (JQuery(...).bfvalidationEngine(...), buildPrompt()/closePrompt())
   was removed: it called a method that was never actually defined
   anywhere in this codebase (the vendored plugin only exposes itself
   as $.fn.validationEngine, not $.fn.bfvalidationEngine), guarded by
   a check on a property that was equally never set - so the branch
   had been dead code, unreachable, since whenever this "bf" renaming
   happened. The vendored jquery.validationEngine.js/-en.js library
   and its CSS have been removed along with it (see
   docs/maintenance/js-libraries-migration-plan.md).

   Each message is also repeated under its field, from the inlineErrorElements
   array that ff_validation() fills. */

var bfFieldErrorObserver = null;

/* Under a field, the message loses its "LABEL : " lead-in; the list keeps it. */
function bfStripFieldPrefix(message) {
    return message.split("\n").map(function (line) {
        var parts = /^[^:\n]{1,60}?[\s\u00a0\u202f]+:[\s\u00a0\u202f]+(\S[\s\S]*)$/.exec(line.trim());

        return parts ? parts[1] : line.trim();
    }).join("\n");
}

/* Starts the message where its field starts, whatever the label width of the theme. */
function bfAlignFieldError(feedback) {
    var anchor = Array.from(feedback.parentElement.querySelectorAll("input:not([type=hidden]), select, textarea"))
        .find(function (control) {
            return control.getClientRects().length > 0;
        });

    feedback.style.marginInlineStart = "";

    if (!anchor) {
        return;
    }

    anchor = anchor.closest(".bfElementGroup, .bfElementGroupNoWrap, .iti") || anchor;

    var field = anchor.getBoundingClientRect();
    var message = feedback.getBoundingClientRect();
    var offset = getComputedStyle(feedback).direction === "rtl" ? message.right - field.right : field.left - message.left;

    if (offset > 1) {
        var margin = parseFloat(getComputedStyle(feedback).marginInlineStart) || 0;
        feedback.style.marginInlineStart = margin + offset + "px";
    }
}

/* Removes the messages under the fields; ff_validation() calls it before each check. */
function bfClearFieldErrors() {
    document.querySelectorAll(".bfQuickMode [data-bf-invalid]").forEach(function (input) {
        var descriptions = (input.getAttribute("aria-describedby") || "").split(/\s+/).filter(function (id) {
            return id !== "" && id !== input.getAttribute("data-bf-invalid");
        });

        if (descriptions.length > 0) {
            input.setAttribute("aria-describedby", descriptions.join(" "));
        } else {
            input.removeAttribute("aria-describedby");
        }

        input.classList.remove("is-invalid");
        input.removeAttribute("aria-invalid");
        input.removeAttribute("data-bf-invalid");
    });
    document.querySelectorAll(".bfQuickMode .bf-field-error").forEach(function (message) {
        message.remove();
    });

    if (bfFieldErrorObserver) {
        bfFieldErrorObserver.disconnect();
    }
}

function bfShowFieldErrors() {
    bfClearFieldErrors();

    var errors = typeof inlineErrorElements !== "undefined" ? inlineErrorElements : [];

    errors.forEach(function (error, index) {
        var name = String(error[0] || "");
        var message = String(error[1] || "").trim();

        if (name === "" || message === "") {
            return;
        }

        var elements = typeof ff_getElementByName === "function" ? ff_getElementByName(name) : null;
        elements = elements || document.getElementById(name);

        if (!elements) {
            return;
        }

        var inputs = elements.nodeType || typeof elements.length !== "number" ? [elements] : Array.from(elements);
        var wrapper = inputs[0] && inputs[0].closest(".bfElemWrap");

        if (!wrapper) {
            return;
        }

        // Widgets such as the phone field keep their value in a hidden input: mark the visible control too.
        if (inputs[0].type === "hidden") {
            var visible = wrapper.querySelector("input:not([type=hidden]), select, textarea");

            if (visible) {
                inputs = inputs.concat(visible);
            }
        }

        var id = "bfFieldError" + index;
        var feedback = wrapper.querySelector(":scope > .bf-field-error");

        if (feedback) {
            id = feedback.id;
            feedback.textContent += "\n" + bfStripFieldPrefix(message);
        } else {
            feedback = document.createElement("div");
            feedback.className = "bf-field-error";
            feedback.id = id;
            feedback.textContent = bfStripFieldPrefix(message);
            wrapper.append(feedback);
            bfAlignFieldError(feedback);

            // Aligns again when the window is resized or when the page of the field is shown.
            bfFieldErrorObserver = bfFieldErrorObserver || new ResizeObserver(function (entries) {
                entries.forEach(function (entry) {
                    var shown = entry.target.querySelector(":scope > .bf-field-error");

                    if (shown) {
                        window.requestAnimationFrame(function () {
                            bfAlignFieldError(shown);
                        });
                    }
                });
            });
            bfFieldErrorObserver.observe(wrapper);
        }

        inputs.forEach(function (input) {
            if (input.hasAttribute("data-bf-invalid")) {
                return;
            }

            var descriptions = (input.getAttribute("aria-describedby") || "").split(/\s+/).filter(Boolean);
            input.setAttribute("aria-describedby", descriptions.concat(id).join(" "));
            input.setAttribute("aria-invalid", "true");
            input.setAttribute("data-bf-invalid", id);
            input.classList.add("is-invalid");
        });
    });
}

/* The inputs of a field, the visible control included for widgets keeping their value in a hidden one. */
function bfFieldInputs(name) {
    var elements = typeof ff_getElementByName === "function" ? ff_getElementByName(name) : null;
    elements = elements || document.getElementById(name);

    if (!elements) {
        return [];
    }

    var inputs = elements.nodeType || typeof elements.length !== "number" ? [elements] : Array.from(elements);
    var wrapper = inputs[0] && inputs[0].closest(".bfElemWrap");

    if (wrapper && inputs[0].type === "hidden") {
        var visible = wrapper.querySelector("input:not([type=hidden]), select, textarea");

        if (visible) {
            inputs = [visible].concat(inputs);
        }
    }

    return inputs;
}

/* ff_validation() concatenates the messages, sometimes without newlines: one line per message. */
function bfErrorLines(error) {
    var text = String(error || "");
    var from = 0;

    (typeof inlineErrorElements !== "undefined" ? inlineErrorElements : []).forEach(function (entry) {
        var message = String(entry[1] || "");
        var at = message.trim() === "" ? -1 : text.indexOf(message, from);

        if (at === -1) {
            return;
        }

        var prefix = text.slice(text.lastIndexOf("\n", at) + 1, at);
        if (at > 0 && text.charAt(at - 1) !== "\n" && !/^\d+ - $/.test(prefix)) {
            text = text.slice(0, at) + "\n" + text.slice(at);
            at++;
        }

        from = at + message.length;
    });

    return text.split("\n");
}

/* Makes each message of the list a link to its field; a message with its own link is left as is. */
function bfLinkErrors() {
    var pending = [];

    (typeof inlineErrorElements !== "undefined" ? inlineErrorElements : []).forEach(function (entry) {
        String(entry[1] || "").split("\n").forEach(function (line) {
            // Compared as the browser shows it, markup of the message included.
            var parsed = new DOMParser().parseFromString(line, "text/html").body.textContent.trim();

            if (parsed !== "") {
                pending.push({ name: String(entry[0] || ""), text: parsed });
            }
        });
    });

    document.querySelectorAll(".bfErrorMessage").forEach(function (summary) {
        var left = pending.slice();

        summary.querySelectorAll(".bfError").forEach(function (item) {
            var text = item.textContent.trim();
            var message = text.replace(/^\d+ - /, "");
            var index = left.findIndex(function (error) {
                return error.text === message;
            });

            if (index === -1) {
                return;
            }

            var name = left.splice(index, 1)[0].name;
            var input = bfFieldInputs(name)[0];

            if (!input || item.querySelector("a")) {
                return;
            }

            input.id = input.id || "bfInvalid_" + name;

            var link = document.createElement("a");
            link.href = "#" + input.id;
            link.setAttribute("data-bf-field", name);
            link.append.apply(link, Array.from(item.childNodes));
            item.append(link);
        });
    });
}

/* Errors under the fields only: the list keeps the messages that belong to no field. */
function bfKeepUnplacedErrors() {
    var placed = [];

    // From the messages of the check, not from the page: text read back from it is never parsed as HTML.
    (typeof inlineErrorElements !== "undefined" ? inlineErrorElements : []).forEach(function (entry) {
        var input = bfFieldInputs(String(entry[0] || ""))[0];
        var wrapper = input && input.closest(".bfElemWrap");

        if (!wrapper || !wrapper.querySelector(":scope > .bf-field-error")) {
            return;
        }

        String(entry[1] || "").split("\n").forEach(function (line) {
            var parsed = new DOMParser().parseFromString(line, "text/html").body.textContent.trim();

            if (parsed !== "") {
                placed.push(parsed);
            }
        });
    });

    document.querySelectorAll(".bfErrorMessage").forEach(function (summary) {
        var left = placed.slice();

        summary.querySelectorAll(".bfError").forEach(function (item) {
            var text = item.textContent.trim();
            var index = left.indexOf(text);

            if (index !== -1) {
                left.splice(index, 1);
            }

            if (index !== -1 || text === "") {
                item.remove();
            }
        });

        if (!summary.querySelector(".bfError")) {
            JQuery(summary).stop(true, true).hide();
        }
    });
}

/* Heads each list with its warning icon and the number of messages left, singular or plural. */
function bfShowErrorTitles() {
    document.querySelectorAll(".bfErrorMessage").forEach(function (summary) {
        var count = summary.querySelectorAll(".bfError").length;

        summary.querySelectorAll(".bfErrorSummaryTitle").forEach(function (title) {
            title.remove();
        });

        if (count === 0) {
            return;
        }

        var singular = summary.getAttribute("data-title-singular") || "Please correct the following issue:";
        var plural = summary.getAttribute("data-title-plural") || "Please correct the following %d issues:";
        var heading = document.createElement("strong");
        heading.className = "bfErrorSummaryTitle";
        var icon = document.createElement("span");
        icon.className = "bfErrorSummaryIcon";
        icon.setAttribute("aria-hidden", "true");
        icon.textContent = "\u26a0\ufe0f";
        heading.append(icon, document.createTextNode(" " + (count === 1 ? singular : plural.replace("%d", count))));
        summary.prepend(heading);
    });
}

/* Without a summary, brings the first message in view; ff_validationFocus() has then shown its page. */
function bfRevealFirstError() {
    window.setTimeout(function () {
        var field = Array.from(document.querySelectorAll(".bfQuickMode .bf-field-error"))
            .map(function (message) {
                return message.closest(".bfElemWrap");
            })
            .find(function (wrapper) {
                return wrapper && wrapper.getClientRects().length > 0;
            });

        if (field) {
            field.scrollIntoView({ behavior: "smooth", block: "center" });
        }
    }, 0);
}

document.addEventListener("click", function (event) {
    var link = event.target.closest(".bfErrorMessage a[data-bf-field]");

    if (!link) {
        return;
    }

    event.preventDefault();

    var name = link.getAttribute("data-bf-field");
    var input = bfFieldInputs(name)[0];
    var page = typeof ff_getPageByName === "function" ? ff_getPageByName(name) : 0;

    if (!input) {
        return;
    }

    if (page > 0 && page !== ff_currentpage && typeof ff_switchpage === "function") {
        ff_switchpage(page, true);
    }

    window.setTimeout(function () {
        input.scrollIntoView({ behavior: "smooth", block: "center" });
        input.focus({ preventScroll: true });
    }, 0);
});

				function bfShowErrors(error){
                                        if (bfShowDefaultErrors) {
                                            JQuery(".bfErrorMessage").html("");
                                            JQuery(".bfErrorMessage").css("display","none");
                                            JQuery(".bfErrorMessage").fadeIn(1500);
                                            var allErrors = "";
                                            var errors = bfErrorLines(error);
                                            for(var i = 0; i < errors.length; i++){
                                                if (errors[i].trim() === "") {
                                                    continue;
                                                }
                                                allErrors += "<div class=\"bfError\">" + errors[i] + "</div>";
                                            }
                                            JQuery(".bfErrorMessage").each(function () {
                                                this.innerHTML = allErrors;
                                            });
                                            JQuery(".bfErrorMessage").css("display","");
                                            bfShowFieldErrors();
                                            if (typeof bfShowErrorSummary !== "undefined" && !bfShowErrorSummary) {
                                                bfKeepUnplacedErrors();
                                                bfRevealFirstError();
                                            } else {
                                                bfLinkErrors();
                                            }
                                            bfShowErrorTitles();
                                        }
				}
