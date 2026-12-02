document.addEventListener("DOMContentLoaded", function () {

    const container = document.getElementById("live-messages");
    const indicator = document.getElementById("new-message-indicator");

    if (!container) return;

    const incidentId = container.dataset.incidentId;

    let lastMessageId = 0;
    let initialized = false;
    let loading = false;
    let sessionEnded = false;
    let pollingTimer = null;

    function stopMessaging(message) {
        sessionEnded = true;

        clearInterval(pollingTimer);

        if (indicator) {
            indicator.hidden = true;
        }

        const notice = document.createElement("p");

        notice.textContent = message;
        notice.setAttribute("role", "alert");

        container.replaceChildren(notice);
    }

    function createMessage(message) {

        const card = document.createElement("article");

        card.className = "chat-message " +
            (message.is_mine ? "chat-mine" : "chat-other");

        const header = document.createElement("div");
        header.className = "chat-message-header";

        const author = document.createElement("strong");
        author.textContent = message.author;

        const time = document.createElement("small");
        time.textContent = message.created_at;

        header.append(author, time);

        const body = document.createElement("p");
        body.className = "chat-message-text";
        body.textContent = message.comment_text;

        card.append(header, body);

        if (message.evidence_path) {

            const img = document.createElement("img");

            img.src = message.evidence_path;
            img.alt = "Additional incident evidence";
            img.loading = "lazy";
            img.className = "chat-evidence-image";

            card.appendChild(img);
        }

        return card;
    }

    async function loadMessages() {

        if (loading || document.hidden || sessionEnded) return;

        loading = true;

        try {

            const response = await fetch(
                "api/get_incident_messages.php?incident_id=" +
                encodeURIComponent(incidentId),
                {
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            if (response.status === 401) {
                stopMessaging(
                    "Your session has expired or ended. Please log in again."
                );

                return;
            }

            if (response.status === 403) {
                stopMessaging(
                    "Access denied. Please log in again or contact the administrator."
                );

                return;
            }

            if (response.status === 404) {
                stopMessaging(
                    "This incident is no longer available."
                );

                return;
            }

            if (!response.ok) {
                throw new Error("Unable to retrieve messages.");
            }

            const data = await response.json();

            if (!data.success || !Array.isArray(data.messages)) {
                throw new Error("Message request failed.");
            }

            const messages = data.messages;

            let latestId = 0;
            let newCount = 0;

            for (const message of messages) {

                const messageId = Number(message.comment_id);

                if (messageId > latestId) {
                    latestId = messageId;
                }

                if (
                    initialized &&
                    messageId > lastMessageId &&
                    !message.is_mine
                ) {
                    newCount++;
                }
            }

            if (newCount > 0 && indicator) {
                indicator.hidden = false;
                indicator.textContent = newCount + " new message(s)";
            }

            container.replaceChildren();

            if (messages.length === 0) {

                const empty = document.createElement("p");
                empty.textContent = "No messages yet.";

                container.appendChild(empty);

            } else {

                const fragment = document.createDocumentFragment();

                for (const message of messages) {
                    fragment.appendChild(createMessage(message));
                }

                container.appendChild(fragment);
            }

            lastMessageId = latestId;
            initialized = true;

        } catch (error) {

            console.error("Messaging error:", error);

        } finally {

            loading = false;
        }
    }

    if (indicator) {

        indicator.addEventListener("click", function () {

            indicator.hidden = true;

            container.scrollIntoView({
                behavior: "smooth",
                block: "start"
            });
        });
    }

    pollingTimer = setInterval(loadMessages, 5000);

    loadMessages();

    document.addEventListener("visibilitychange", function () {

        if (!document.hidden && !sessionEnded) {
            loadMessages();
        }
    });
});