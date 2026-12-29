class CustomModalPlugin {
    constructor(options = {}) {
        this.modalId = options.modalId || `custom-modal-${Date.now()}`;
        this.modal = this.createModal(options.customButtons);
        document.body.appendChild(this.modal);
        this.onClose = options.onClose || null;
    }

    /** The word of the panel's own language, which the page carries. */
    static word(name) {
        return document.getElementById(`message-${name}-word`)?.dataset.text || JSON.parse(document.getElementById("k-panel-words")?.textContent || "{}")[name] || { cancel: "Cancel", ok: "OK", close: "Close" }[name];
    }

    createModal(customButtons) {
        const modal = document.createElement("div");
        modal.className = "modal fade custom-modal-view k-dialog k-dialog--turn";
        modal.id = this.modalId;
        modal.setAttribute("tabindex", "-1");
        modal.setAttribute("role", "dialog");
        modal.setAttribute("aria-modal", "true");
        modal.setAttribute("aria-labelledby", `${this.modalId}-title`);
        modal.setAttribute("aria-hidden", "true");

        const buttonHTML = customButtons
            ? customButtons
                  .map(
                      btn =>
                          `<button type="button" class="${btn.class}" id="${this.modalId}-${btn.id}">${btn.text}</button>`
                  )
                  .join("")
            : "";

        // The lamp of the switch that was pressed lights up or goes out, before anything is answered.
        modal.innerHTML = `
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="k-turn k-night" id="${this.modalId}-turn" data-k-turn="on" aria-hidden="true"><i class="k-turn__lamp"></i></div>
                    <button type="button" class="k-dialog__close is-on-night" data-bs-dismiss="modal" aria-label="${CustomModalPlugin.word('close')}"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
                    <div class="modal-body k-turn__asks">
                        <h2 class="modal-title" id="${this.modalId}-title"></h2>
                        <div class="k-turn__says" id="${this.modalId}-message"></div>
                        <div class="k-turn__answers">
                            ${buttonHTML}
                            <button type="button" class="btn btn-secondary" id="${this.modalId}-cancel-button" data-bs-dismiss="modal">${CustomModalPlugin.word('cancel')}</button>
                            <button type="button" class="btn btn-primary" id="${this.modalId}-ok-button" data-bs-dismiss="modal">${CustomModalPlugin.word('ok')}</button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        return modal;
    }

    show({ turnsOn = true, isChoice = false, title, message, fields, confirmText, cancelText, onConfirm, customCallbacks }) {
        const turn = document.getElementById(`${this.modalId}-turn`);
        turn.dataset.kTurn = turnsOn ? "on" : "off";
        turn.toggleAttribute("data-k-choice", isChoice);
        document.getElementById(`${this.modalId}-title`).innerText =
            title || "";
        document.getElementById(`${this.modalId}-message`).innerHTML =
            message || "";

        const okButton = document.getElementById(`${this.modalId}-ok-button`);
        const cancelButton = document.getElementById(`${this.modalId}-cancel-button`);
        if (confirmText) okButton.innerText = confirmText;
        if (cancelText && cancelButton) cancelButton.innerText = cancelText;
        okButton.onclick = () => {
            if (typeof onConfirm === "function") onConfirm();
            this.hide();
        };

        if (fields) {
            this.draw(fields, okButton);
        }

        if (customCallbacks) {
            Object.keys(customCallbacks).forEach(id => {
                const button = document.getElementById(`${this.modalId}-${id}`);
                if (button) {
                    button.onclick = customCallbacks[id];
                }
            });
        }

        $(`#${this.modalId}`).modal("show");
    }

    /** The fields belong to the form by its id, so they leave with the dialog: the next one draws its own. Enter confirms, as the button does. */
    draw(fields, okButton) {
        document.getElementById(`${this.modalId}-message`).after(fields);
        $(`#${this.modalId}`).one("hidden.bs.modal", () => fields.remove());
        fields.addEventListener("keydown", (event) => {
            if (event.key === "Enter" && event.target.tagName === "INPUT") {
                event.preventDefault();
                okButton.click();
            }
        });
    }

    hide() {
        $(`#${this.modalId}`).modal("hide");
        if (typeof this.onClose === "function") {
            this.onClose();
        }
    }
}

// Usage Example
const modalInstances = new Map();

document.querySelector("body").addEventListener("click", function(event) {
    if (event.target.classList.contains("custom-modal-plugin")) {
        event.preventDefault();
        try {
            document.querySelectorAll('.custom-modal-view').forEach((el) => {
                const instance = bootstrap.Modal.getInstance(el);
                if (instance) {
                    instance.hide();
                }
            });
        } catch (e) {
        }

        const modalId = `custom-modal-${Date.now()}`;
        const modal = new CustomModalPlugin({ modalId });
        modalInstances.set(modalId, modal);

        const onTitle = event.target.dataset.onTitle;
        const offTitle = event.target.dataset.offTitle;
        const onMessage = event.target.dataset.onMessage;
        const offMessage = event.target.dataset.offMessage;
        const onConfirmText = event.target.dataset.onConfirmText ?? event.target.dataset.onButtonText;
        const offConfirmText = event.target.dataset.offConfirmText ?? event.target.dataset.offButtonText;
        const onCancelText = event.target.dataset.onCancelText;
        const offCancelText = event.target.dataset.offCancelText;
        const modalType = event.target.dataset.modalType;
        const inputElement = event.target;
        const inputElementForm = document.querySelector(
            event.target.dataset.modalForm
        );
        const isChecked = inputElement.checked;
        const title = isChecked ? onTitle : offTitle;
        const message = isChecked ? onMessage : offMessage;
        const confirmText = (isChecked ? onConfirmText : offConfirmText) || CustomModalPlugin.word(inputElement.type === "radio" ? "choose" : (isChecked ? "turn_on" : "turn_off"));
        const cancelText = isChecked ? onCancelText : offCancelText;

        const verification = event.target.dataset.verification;

        if (verification && verification === "firebase-auth") {
            if (!checkFirebaseAuthVerification()) {
                return false;
            }
        }
        const shouldReload = event.target.dataset.reload === "true";
        modal.show({
            turnsOn: isChecked,
            isChoice: inputElement.type === "radio",
            title,
            message,
            fields: modalType === "input-change-form" ? PanelConfirmation.fieldsFor(inputElementForm) : null,
            confirmText,
            cancelText,
            onConfirm: () => {
                if (modalType === "input-change") {
                    if (inputElement.type === "checkbox") {
                        inputElement.checked = !inputElement.checked;
                    } else if (
                        inputElement.type === "radio" &&
                        !inputElement.checked
                    ) {
                        inputElement.checked = true;
                    }
                } else if (modalType === "input-change-form") {
                    if (inputElement.type === "checkbox") {
                        inputElement.checked = !inputElement.checked;
                    } else if (
                        inputElement.type === "radio" &&
                        !inputElement.checked
                    ) {
                        inputElement.checked = true;
                    }
                    if (
                        inputElementForm &&
                        inputElementForm.tagName === "FORM"
                    ) {
                        if (inputElement.type === "checkbox") {
                            PanelConfirmation.shownAsMade = {
                                address: $(inputElementForm).attr("action"),
                                putBack: () => { inputElement.checked = !inputElement.checked; },
                            };
                        }
                        $(inputElementForm).submit();
                    }
                }
                if (shouldReload) {
                    setTimeout(() => {
                        window.location.reload();
                    }, 1000);
                }

            },
            customCallbacks: {
                customAction: () => {
                }
            }
        });
    }
});
