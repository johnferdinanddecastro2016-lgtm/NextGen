const paymentPreview = document.getElementById("payment-qr-dialog");
const paymentBadge = document.querySelector("[data-payment-unread-badge]");
if (paymentBadge) {
    let refreshingPayments = false;
    const refreshPaymentBadge = async () => {
        if (document.hidden || refreshingPayments) return;
        refreshingPayments = true;
        try {
            const response = await fetch(paymentBadge.dataset.countUrl, {
                credentials: "same-origin",
                cache: "no-store",
                headers: { Accept: "application/json" },
            });
            if (!response.ok || response.redirected) return;
            const { count } = await response.json();
            if (!Number.isInteger(count) || count < 0) return;
            paymentBadge.hidden = count === 0;
            paymentBadge.textContent = count > 99 ? "99+" : String(count);
            paymentBadge.setAttribute("aria-label", `${count} new payments`);
        } catch {
            // Keep the last count if the connection is temporarily unavailable.
        } finally {
            refreshingPayments = false;
        }
    };
    const paymentBadgeInterval = window.setInterval(refreshPaymentBadge, 15000);
    window.addEventListener("focus", refreshPaymentBadge);
    window.addEventListener(
        "pagehide",
        () => {
            window.clearInterval(paymentBadgeInterval);
            window.removeEventListener("focus", refreshPaymentBadge);
        },
        { once: true },
    );
}
const carouselStates = new WeakMap();
const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

function initializeCarousels(root = document, previousStates = new Map()) {
    root.querySelectorAll("[data-resource-carousel]").forEach((carousel) => {
        if (carouselStates.has(carousel)) return;
        const slides = [...carousel.querySelectorAll("[data-carousel-slide]")];
        if (slides.length < 2) return;
        const previous = previousStates.get(carousel.dataset.resourceCarousel);
        const state = {
            index: previous?.index ?? 0,
            paused: previous?.paused ?? reducedMotion.matches,
        };
        const show = (index) => {
            state.index = (index + slides.length) % slides.length;
            slides.forEach((slide, position) => {
                slide.hidden = position !== state.index;
            });
            carousel
                .querySelectorAll("[data-carousel-go]")
                .forEach((button) => {
                    const selected =
                        Number(button.dataset.carouselGo) === state.index;
                    button.setAttribute("aria-current", String(selected));
                    button.style.opacity = selected ? "1" : "0.5";
                });
            carousel.querySelector("[data-carousel-count]").textContent =
                `${state.index + 1} / ${slides.length}`;
        };
        const pauseButton = carousel.querySelector("[data-carousel-toggle]");
        const updatePause = () => {
            pauseButton.textContent = state.paused ? "Play" : "Pause";
            pauseButton.setAttribute("aria-pressed", String(state.paused));
            pauseButton.setAttribute(
                "aria-label",
                state.paused ? "Play slideshow" : "Pause slideshow",
            );
        };
        carousel
            .querySelector("[data-carousel-previous]")
            .addEventListener("click", () => show(state.index - 1));
        carousel
            .querySelector("[data-carousel-next]")
            .addEventListener("click", () => show(state.index + 1));
        carousel
            .querySelectorAll("[data-carousel-go]")
            .forEach((button) =>
                button.addEventListener("click", () =>
                    show(Number(button.dataset.carouselGo)),
                ),
            );
        pauseButton.addEventListener("click", () => {
            state.paused = !state.paused;
            updatePause();
        });
        carouselStates.set(carousel, { state, show });
        show(state.index);
        updatePause();
    });
}

initializeCarousels();
const carouselInterval = window.setInterval(() => {
    if (document.hidden) return;
    document
        .querySelectorAll("[data-resource-carousel]")
        .forEach((carousel) => {
            const controller = carouselStates.get(carousel);
            const focusedOnControls =
                carousel.contains(document.activeElement) &&
                !document.activeElement?.matches("[data-carousel-toggle]");
            if (
                !controller ||
                controller.state.paused ||
                carousel.matches(":hover") ||
                focusedOnControls
            )
                return;
            controller.show(controller.state.index + 1);
        });
}, 2000);
window.addEventListener(
    "pagehide",
    () => window.clearInterval(carouselInterval),
    { once: true },
);

const availabilityList = document.querySelector("[data-availability-list]");
if (availabilityList) {
    let refreshing = false;
    const refreshAvailability = async () => {
        if (
            document.hidden ||
            refreshing ||
            availabilityList.contains(document.activeElement)
        )
            return;
        refreshing = true;
        try {
            const response = await fetch(window.location.href, {
                credentials: "same-origin",
                cache: "no-store",
                headers: { Accept: "text/html" },
            });
            if (!response.ok || response.redirected) return;
            const page = new DOMParser().parseFromString(
                await response.text(),
                "text/html",
            );
            const updatedList = page.querySelector("[data-availability-list]");
            if (
                updatedList &&
                !availabilityList.contains(document.activeElement)
            ) {
                const previousStates = new Map();
                availabilityList
                    .querySelectorAll("[data-resource-carousel]")
                    .forEach((carousel) => {
                        const controller = carouselStates.get(carousel);
                        if (controller)
                            previousStates.set(
                                carousel.dataset.resourceCarousel,
                                { ...controller.state },
                            );
                    });
                availabilityList.innerHTML = updatedList.innerHTML;
                initializeCarousels(availabilityList, previousStates);
            }
        } catch {
            // Keep the last available listings while the connection is unavailable.
        } finally {
            refreshing = false;
        }
    };
    const interval = window.setInterval(refreshAvailability, 2000);
    window.addEventListener("pagehide", () => window.clearInterval(interval), {
        once: true,
    });
}

if (paymentPreview) {
    let previousOverflow = "";
    document.querySelectorAll("[data-payment-preview]").forEach((link) => {
        link.addEventListener("click", (event) => {
            if (typeof paymentPreview.showModal !== "function") return;
            event.preventDefault();
            previousOverflow = document.documentElement.style.overflow;
            paymentPreview.showModal();
            document.documentElement.style.overflow = "hidden";
        });
    });
    paymentPreview
        .querySelector("[data-payment-preview-close]")
        .addEventListener("click", () => paymentPreview.close());
    paymentPreview.addEventListener("click", (event) => {
        if (event.target !== paymentPreview) return;
        const bounds = paymentPreview.getBoundingClientRect();
        if (
            event.clientX < bounds.left ||
            event.clientX > bounds.right ||
            event.clientY < bounds.top ||
            event.clientY > bounds.bottom
        )
            paymentPreview.close();
    });
    paymentPreview.addEventListener("close", () => {
        document.documentElement.style.overflow = previousOverflow;
    });
}

document.querySelectorAll("[data-print-report]").forEach((button) => {
    button.addEventListener("click", () => window.print());
});

document.querySelectorAll("form").forEach((form) => {
    form.addEventListener("submit", (event) => {
        if (event.defaultPrevented) return;
        if (form.dataset.submitting === "true") {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = "true";
        const button =
            event.submitter ||
            form.querySelector('button:not([type="button"])');
        button?.classList.add("is-submitting");
        button?.setAttribute("aria-busy", "true");
    });
});

window.addEventListener("pageshow", () => {
    document
        .querySelectorAll("form[data-submitting]")
        .forEach((form) => delete form.dataset.submitting);
    document.querySelectorAll(".is-submitting").forEach((button) => {
        button.classList.remove("is-submitting");
        button.removeAttribute("aria-busy");
    });
});

document.querySelectorAll("[data-room-photo]").forEach((container) => {
    const input = container.querySelector('input[type="file"]');
    const preview = container.querySelector("[data-photo-preview]");
    const placeholder = container.querySelector("[data-photo-placeholder]");
    const feedback = container.querySelector("[data-photo-feedback]");
    const originalSource = preview.getAttribute("src") || "";
    let previewUrl;

    input.addEventListener("change", () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        feedback.textContent = "";
        input.setCustomValidity("");
        const file = input.files[0];
        const supportedTypes = [
            "image/jpeg",
            "image/png",
            "image/webp",
            "image/gif",
            "image/bmp",
        ];
        const error =
            file &&
            (!supportedTypes.includes(file.type)
                ? "Choose a JPG, PNG, WebP, GIF, or BMP image."
                : file.size > 2 * 1024 * 1024
                  ? "Choose an image smaller than 2 MB."
                  : "");

        if (error) {
            feedback.textContent = error;
            input.setCustomValidity(error);
        }
        const source =
            file && !error
                ? (previewUrl = URL.createObjectURL(file))
                : originalSource;
        if (source) {
            preview.setAttribute("src", source);
        } else {
            preview.removeAttribute("src");
        }
        preview.hidden = !source;
        placeholder.hidden = !!source;
    });
});

document.querySelectorAll("[data-resource-type]").forEach((typeInput) => {
    const form = typeInput.form;
    const quantityField = form.querySelector("[data-cottage-quantity]");
    const quantityInput = quantityField?.querySelector('[name="quantity"]');
    const updateQuantityField = () => {
        const isCottage = typeInput.value === "Cottage";
        quantityField.hidden = !isCottage;
        quantityInput.disabled = !isCottage;
        quantityInput.required = isCottage;
        if (!isCottage) quantityInput.value = "1";
    };

    typeInput.addEventListener("change", updateQuantityField);
    updateQuantityField();
});

document.querySelectorAll("[data-booking-form]").forEach((form) => {
    const room = form.querySelector('[name="resource_id"]');
    const checkIn = form.querySelector('[name="check_in"]');
    const checkOut = form.querySelector('[name="check_out"]');
    const units = form.querySelector('[name="units"]');
    const paymentMethod = form.querySelector('[name="payment_method"]');
    const unitsPanel = form.querySelector("[data-cottage-units]");
    const currency = new Intl.NumberFormat("en-PH", {
        style: "currency",
        currency: "PHP",
    });
    const setText = (name, value) => {
        form.querySelector(`[data-booking-${name}]`).textContent = value;
    };
    const updateSummary = () => {
        const option = room.selectedOptions[0];
        const selected = !!option?.value;
        const rate = selected ? Number(option.dataset.rate) : 0;
        const isCottage = selected && option.dataset.type === "Cottage";
        unitsPanel.hidden = !isCottage;
        units.disabled = !isCottage;
        units.required = isCottage;
        units.max = isCottage ? option.dataset.quantity : "";
        if (!isCottage) units.value = "1";
        else if (Number(units.value) > Number(units.max))
            units.value = units.max;
        const image = form.querySelector("[data-booking-image]");
        const photo = selected ? option.dataset.image : "";
        image.hidden = !photo;
        form.querySelector("[data-booking-placeholder]").hidden = !!photo;
        if (photo) {
            image.src = photo;
            image.alt = option.dataset.name;
        } else {
            image.removeAttribute("src");
        }
        setText("name", selected ? option.dataset.name : "Choose your room");
        setText("type", selected ? option.dataset.type : "Your selected space");
        setText(
            "capacity",
            selected
                ? option.dataset.capacity === "unlimited"
                    ? "No guest limit"
                    : `Up to ${option.dataset.capacity} guests`
                : "Room details will appear here.",
        );
        setText("rate", selected ? currency.format(rate) : "--");
        checkOut.min = checkIn.value || checkIn.min;
        const start = checkIn.valueAsNumber;
        const end = checkOut.valueAsNumber;
        const validDates =
            Number.isFinite(start) && Number.isFinite(end) && end >= start;
        const days = validDates
            ? Math.max(1, Math.round((end - start) / 86400000))
            : 0;
        setText(
            "duration",
            validDates
                ? `${days} ${days === 1 ? "day / night" : "days / nights"}`
                : "Select your dates",
        );
        const total =
            Math.round(
                rate * days * (isCottage ? Number(units.value || 1) : 1) * 100,
            ) / 100;
        setText(
            "total",
            selected && validDates ? currency.format(total) : "--",
        );
        const fullTransfer = ["gcash", "bank_transfer"].includes(
            paymentMethod?.value,
        );
        const paymentLabel = form.querySelector("[data-booking-payment-label]");
        if (paymentLabel)
            paymentLabel.textContent = fullTransfer
                ? "Full payment (100%)"
                : `Deposit (${form.dataset.depositPercentage}%)`;
        const amountDue = fullTransfer
            ? total
            : Math.round(total * Number(form.dataset.depositPercentage)) / 100;
        setText(
            "deposit",
            selected && validDates ? currency.format(amountDue) : "--",
        );
    };
    [room, checkIn, checkOut, units, paymentMethod]
        .filter(Boolean)
        .forEach((input) => input.addEventListener("change", updateSummary));
    updateSummary();
});

document.querySelectorAll("[data-customer-payment]").forEach((form) => {
    const updatePaymentMethod = () => {
        const selected = form.querySelector('[name="method"]');
        const transfer = selected && selected.value !== "cash";
        const ready = selected?.dataset.ready === "1";
        const gateway = form.dataset.gatewayEnabled === "1";
        form.querySelectorAll("[data-payment-account]").forEach((panel) => {
            panel.hidden = panel.dataset.paymentAccount !== selected?.value;
        });
        form.querySelector("[data-transfer-fields]").hidden =
            !transfer || !ready;
        form.querySelectorAll("[data-transfer-fields] input").forEach(
            (input) => {
                input.required = !!transfer && ready;
                input.disabled = !transfer || !ready;
            },
        );
        const submit = form.querySelector("[data-payment-submit]");
        submit.disabled = !ready;
        submit.textContent = !transfer
            ? "Save cash preference"
            : gateway
              ? "Continue to secure checkout"
              : "Submit payment proof";
    };
    updatePaymentMethod();
});

document.querySelectorAll("[data-notification-action]").forEach((form) => {
    form.addEventListener("submit", async (event) => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        const feedback = document.querySelector("[data-notification-feedback]");
        const button = event.submitter || form.querySelector("button");
        feedback.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: "POST",
                credentials: "same-origin",
                headers: { Accept: "application/json" },
                body: new FormData(form),
            });
            const result = await response.json();
            if (!response.ok)
                throw new Error(
                    Object.values(result.errors || {})
                        .flat()
                        .join(" ") ||
                        result.message ||
                        "Unable to complete the notification action.",
                );
            feedback.textContent = result.status
                ? `Notification action completed. Current status: ${result.status.replaceAll("_", " ")}.`
                : "Notification retry queued.";
            feedback.classList.remove("text-red-700");
            feedback.classList.add("text-green-700");
            feedback.hidden = false;
            button?.setAttribute("disabled", "disabled");
            button?.setAttribute("aria-busy", "false");
        } catch (error) {
            feedback.textContent =
                error.message ||
                "Connection failed. Check the recorded status before trying again.";
            feedback.classList.remove("text-green-700");
            feedback.classList.add("text-red-700");
            feedback.hidden = false;
            delete form.dataset.submitting;
            button?.classList.remove("is-submitting");
            button?.removeAttribute("aria-busy");
        }
    });
});

function constrainNumericInput(input) {
    const phone = ["phone", "guest_phone", "contact_phone"].includes(input.name);
    if (!phone && !input.hasAttribute("data-digits-only")) return;
    input.inputMode = "numeric";
    input.pattern = phone ? "[0-9]{1,11}" : "[0-9]+";
    if (phone) input.maxLength = 11;
    input.addEventListener("input", () => {
        input.value = input.value.replace(/[^0-9]/g, "").slice(0, input.maxLength > 0 ? input.maxLength : undefined);
    });
}
document.querySelectorAll("input").forEach(constrainNumericInput);
