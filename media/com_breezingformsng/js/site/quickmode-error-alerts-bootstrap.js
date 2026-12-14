/* global bfShowDefaultErrors, bfShowErrorSummary, bfErrorPageScoped, ff_currentpage, inlineErrorElements */
/* global ff_getElementByName, ff_getPageByName, ff_switchpage */
/* exported bfShowErrors */

/* Extracted from BFQuickMode's inline headers() script. The per-field error
   array is populated by ff_validation() before bfShowErrors() is called. */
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

/* Under a field, the message loses its "LABEL : " lead-in; the summary keeps it. */
function bfStripFieldPrefix(message) {
    return message.split("\n").map(function (line) {
        var parts = /^[^:\n]{1,60}?[\s\u00a0\u202f]+:[\s\u00a0\u202f]+(\S[\s\S]*)$/.exec(line.trim());

        return parts ? parts[1] : line.trim();
    }).join("\n");
}

function bfShowErrors(error) {
    if (!bfShowDefaultErrors) {
        return;
    }

    var previousFeedbackIds = new Set(Array.from(document.querySelectorAll(".bfQuickMode .bf-field-error"))
        .map(function (message) {
            return message.id;
        })
        .filter(Boolean));

    document.querySelectorAll(".bfQuickMode [aria-describedby]").forEach(function (field) {
        var descriptions = (field.getAttribute("aria-describedby") || "").split(/\s+/).filter(Boolean);
        var remaining = descriptions.filter(function (description) {
            return !previousFeedbackIds.has(description);
        });

        if (remaining.length > 0) {
            field.setAttribute("aria-describedby", remaining.join(" "));
        } else {
            field.removeAttribute("aria-describedby");
        }
    });

    document.querySelectorAll(".bfQuickMode .is-invalid").forEach(function (field) {
        field.classList.remove("is-invalid");
        field.removeAttribute("aria-invalid");
    });
    document.querySelectorAll(".bfQuickMode .bf-field-error").forEach(function (message) {
        message.remove();
    });

    var fieldErrors = [];
    var validationErrors = typeof inlineErrorElements !== "undefined" ? inlineErrorElements : [];
    var aggregate = String(error || "");

    for (var index = 0; index < validationErrors.length; index++) {
        var fieldName = String(validationErrors[index][0] || "");
        var rawMessage = String(validationErrors[index][1] || "");
        var message = rawMessage.trim();

        if (fieldName === "" || message === "") {
            continue;
        }

        // ff_validation concatenates these same messages, sometimes without newlines,
        // each after the number of its field: both leave the list, the field keeps the message.
        var aggregateIndex = aggregate.indexOf(message);
        if (aggregateIndex !== -1) {
            var precedingText = aggregate.slice(aggregate.lastIndexOf("\n", aggregateIndex) + 1, aggregateIndex);
            var start = /^\d+ - $/.test(precedingText) ? aggregateIndex - precedingText.length : aggregateIndex;
            aggregate = aggregate.slice(0, start) + "\n" + aggregate.slice(aggregateIndex + message.length);
        }

        var existing = fieldErrors.find(function (fieldError) {
            return fieldError.name === fieldName;
        });

        if (existing) {
            existing.message += "\n" + message;
        } else {
            fieldErrors.push({ name: fieldName, message: message });
        }
    }

    var linkedErrors = [];

    fieldErrors.forEach(function (fieldError, fieldIndex) {
        if (typeof ff_getElementByName !== "function") {
            return;
        }

        var fieldElements = ff_getElementByName(fieldError.name);
        var inputs = fieldElements && typeof fieldElements.length === "number" && !fieldElements.nodeType
            ? Array.from(fieldElements)
            : [fieldElements];
        var firstInput = inputs.find(function (input) {
            return input && input.nodeType === 1;
        });

        if (!firstInput) {
            return;
        }

        var field = firstInput.closest(".bfElemWrap");

        if (!field) {
            return;
        }

        var fieldId = firstInput.id;

        if (!fieldId) {
            fieldId = "bfInvalidField" + fieldIndex;
            firstInput.id = fieldId;
        }

        var feedbackId = fieldId + "Feedback";
        inputs.forEach(function (input) {
            if (!input || input.nodeType !== 1) {
                return;
            }

            input.classList.add("is-invalid");
            input.setAttribute("aria-invalid", "true");
            var descriptions = (input.getAttribute("aria-describedby") || "").split(/\s+/).filter(Boolean);

            if (descriptions.indexOf(feedbackId) === -1) {
                descriptions.push(feedbackId);
            }

            input.setAttribute("aria-describedby", descriptions.join(" "));
        });

        var feedback = document.createElement("div");
        // d-block: the message follows the group of the field, where Bootstrap would hide it.
        feedback.className = "invalid-feedback bf-field-error d-block";
        feedback.id = feedbackId;
        feedback.textContent = bfStripFieldPrefix(fieldError.message);
        field.append(feedback);

        linkedErrors.push({ id: fieldId, name: fieldError.name, message: fieldError.message });
    });

    var summaries = Array.from(document.querySelectorAll(".bfErrorMessage"));
    summaries.forEach(function (summary) {
        summary.replaceChildren();
        summary.style.display = "none";
    });

    var aggregateErrors = aggregate.split("\n").map(function (message) {
        return message.trim();
    }).filter(Boolean);
    var linkedNames = new Set(linkedErrors.map(function (fieldError) {
        return fieldError.name;
    }));
    var fallbackErrors = fieldErrors.filter(function (fieldError) {
        return !linkedNames.has(fieldError.name);
    }).map(function (fieldError) {
        return fieldError.message;
    });

    fallbackErrors = fallbackErrors.concat(aggregateErrors);

    // Under the fields only: the summary keeps the errors that belong to no field.
    var withSummary = typeof bfShowErrorSummary === "undefined" || bfShowErrorSummary;
    var listedErrors = withSummary ? linkedErrors : [];

    if (!withSummary) {
        bfRevealFirstError();
    }

    var count = listedErrors.length + fallbackErrors.length;
    if (count === 0) {
        return;
    }

    summaries.forEach(function (summary) {
        var title = document.createElement("strong");
        title.className = "bfErrorSummaryTitle";
        var singular = summary.getAttribute("data-title-singular") || "Please correct the following issue:";
        var plural = summary.getAttribute("data-title-plural") || "Please correct the following %d issues:";
        var icon = document.createElement("span");
        icon.className = "bfErrorSummaryIcon";
        icon.setAttribute("aria-hidden", "true");
        icon.textContent = "\u26a0\ufe0f";
        title.append(icon, document.createTextNode(" " + (count === 1 ? singular : plural.replace("%d", count))));

        var list = document.createElement("ul");
        list.className = "bfErrorSummaryList";

        listedErrors.forEach(function (fieldError) {
            var link = document.createElement("a");
            link.href = "#" + fieldError.id;
            link.setAttribute("data-bf-field", fieldError.name);
            link.textContent = fieldError.message;

            var item = document.createElement("li");
            item.append(link);
            list.append(item);
        });

        fallbackErrors.forEach(function (message) {
            var item = document.createElement("li");
            item.className = "bfError";
            item.textContent = message;
            list.append(item);
        });

        if (withSummary) {
            summary.append(title);
        }

        summary.append(list);
    });

    if (bfErrorPageScoped) {
        var pageSummary = document.querySelector("#bfPage" + ff_currentpage + " .bfErrorMessage");

        if (pageSummary) {
            pageSummary.style.display = "";
        }
    } else {
        summaries.forEach(function (summary) {
            summary.style.display = "";
        });
    }
}

document.addEventListener("click", function (event) {
    var link = event.target.closest(".bfErrorSummaryList a[data-bf-field]");

    if (!link) {
        return;
    }

    event.preventDefault();
    var fieldName = link.getAttribute("data-bf-field");
    var fieldElements = typeof ff_getElementByName === "function" ? ff_getElementByName(fieldName) : null;
    var inputs = fieldElements && typeof fieldElements.length === "number" && !fieldElements.nodeType
        ? Array.from(fieldElements)
        : [fieldElements];
    var input = inputs.find(function (field) {
        return field && field.nodeType === 1;
    });
    var page = typeof ff_getPageByName === "function" ? ff_getPageByName(fieldName) : 0;

    if (!input) {
        return;
    }

    if (page > 0 && page !== ff_currentpage && typeof ff_switchpage === "function") {
        ff_switchpage(page, true);
    }

    window.setTimeout(function () {
        input.scrollIntoView({ behavior: "smooth", block: "center" });
        input.focus();
    }, 0);
});
