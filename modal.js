/* Login and registration modals */

const loginModal = document.getElementById("login-modal");
const registerModal = document.getElementById("register-modal");

const openLogin = document.getElementById("open-login");
const switchToRegister = document.getElementById("switch-to-register");
const switchToLogin = document.getElementById("switch-to-login");

const loginForm = document.getElementById("login-form");
const registerForm = document.getElementById("register-form");

const loginMessage = document.getElementById("modal-login-message");
const registerMessage = document.getElementById("modal-register-message");
const portalMessage = document.getElementById("portal-message");

const accountName = document.getElementById("account-name");
const logoutButton = document.getElementById("logout-button");

let previousFocus = null;
let redirectAfterLogin = null;

/* Display messages */

function showMessage(element, message, success = false) {
    element.textContent = message;
    element.classList.toggle("success", success);
}

function clearMessages() {
    showMessage(loginMessage, "");
    showMessage(registerMessage, "");
    showMessage(portalMessage, "");
}

/* Open and close modals */

function openModal(modal) {
    if (loginModal.hidden && registerModal.hidden) {
        previousFocus = document.activeElement;
    }

    clearMessages();

    loginModal.hidden = true;
    registerModal.hidden = true;

    modal.hidden = false;

    modal.querySelector(".modal-content").scrollTop = 0;

    document.body.classList.add("modal-open");

    modal.querySelector(".close-modal").focus();
}

function closeModals() {
    if (loginModal.hidden && registerModal.hidden) {
        return;
    }

    loginModal.hidden = true;
    registerModal.hidden = true;

    redirectAfterLogin = null;

    document.body.classList.remove("modal-open");

    if (previousFocus) {
        previousFocus.focus();
    }
}

/* Modal navigation */

openLogin.addEventListener("click", function(event) {
    event.preventDefault();

    redirectAfterLogin = null;

    openModal(loginModal);
});

switchToRegister.addEventListener("click", function(event) {
    event.preventDefault();
    openModal(registerModal);
});

switchToLogin.addEventListener("click", function(event) {
    event.preventDefault();
    openModal(loginModal);
});

document.querySelectorAll(".close-modal").forEach(function(button) {
    button.addEventListener("click", closeModals);
});

document.querySelectorAll(".modal").forEach(function(modal) {
    modal.addEventListener("click", function(event) {
        if (event.target === modal) {
            closeModals();
        }
    });
});

/* Keyboard accessibility */

document.addEventListener("keydown", function(event) {
    const modal = [loginModal, registerModal].find(
        item => !item.hidden
    );

    if (!modal) {
        return;
    }

    if (event.key === "Escape") {
        closeModals();
        return;
    }

    if (event.key === "Tab") {
        const controls = Array.from(
            modal.querySelectorAll(
                'button:not(:disabled), input:not(:disabled):not([type="hidden"]), a[href]'
            )
        ).filter(function(element) {
            return element.getClientRects().length > 0;
        });

        if (controls.length === 0) {
            return;
        }

        const first = controls[0];
        const last = controls[controls.length - 1];

        if (!controls.includes(document.activeElement)) {
            event.preventDefault();
            first.focus();

        } else if (
            event.shiftKey &&
            document.activeElement === first
        ) {
            event.preventDefault();
            last.focus();

        } else if (
            !event.shiftKey &&
            document.activeElement === last
        ) {
            event.preventDefault();
            first.focus();
        }
    }
});

/* Get CSRF token */

async function getCsrfToken(url) {
    const response = await fetch(url, {
        method: "GET",
        credentials: "same-origin",
        cache: "no-store"
    });

    if (!response.ok) {
        throw new Error("Unable to retrieve security token.");
    }

    const data = await response.json();

    if (typeof data.csrf_token !== "string" || !data.csrf_token) {
        throw new Error("Invalid security token.");
    }

    return data.csrf_token;
}

/* Check current session */

async function getSession() {
    const response = await fetch("api/session.php", {
        credentials: "same-origin",
        cache: "no-store"
    });

    if (!response.ok) {
        throw new Error("Session check failed.");
    }

    return await response.json();
}

/* Reset password visibility */

function resetPasswordVisibility(form) {
    form.querySelectorAll(".modal-password-toggle").forEach(function(button) {
        const input = document.getElementById(
            button.dataset.passwordTarget
        );

        if (input) {
            input.type = "password";

            button.textContent = "Show";
            button.setAttribute("aria-label", "Show password");
        }
    });
}

/* Resident registration */

registerForm.addEventListener("submit", async function(event) {
    event.preventDefault();

    const submitButton = registerForm.querySelector(
        'button[type="submit"]'
    );

    if (submitButton.disabled) {
        return;
    }

    showMessage(registerMessage, "");

    const password = document.getElementById("reg-password");
    const confirmPassword = document.getElementById("reg-confirm-password");

    if (password.value !== confirmPassword.value) {
        showMessage(
            registerMessage,
            "Passwords do not match. Please try again."
        );

        confirmPassword.focus();
        return;
    }

    submitButton.disabled = true;

    const formData = new FormData(registerForm);

    try {
        const token = await getCsrfToken(
            "api/registration_csrf.php"
        );

        formData.set("csrf_token", token);

        const response = await fetch("api/register.php", {
            method: "POST",
            body: formData,
            credentials: "same-origin"
        });

        const result = await response.json();

        if (!response.ok) {
            showMessage(
                registerMessage,
                result.message || "Registration failed."
            );

            return;
        }

        registerForm.reset();
        resetPasswordVisibility(registerForm);

        if (!registerModal.hidden) {
            openModal(loginModal);

            showMessage(
                loginMessage,
                result.message || "Registration successful! You can now log in.",
                true
            );
        } else {
            showMessage(
                portalMessage,
                "Registration successful! You can now log in.",
                true
            );
        }

    } catch (error) {
        console.error(error);

        showMessage(
            registerModal.hidden ? portalMessage : registerMessage,
            "Unable to connect to the registration server."
        );

    } finally {
        submitButton.disabled = false;
    }
});

/* Resident login */

loginForm.addEventListener("submit", async function(event) {
    event.preventDefault();

    const submitButton = loginForm.querySelector(
        'button[type="submit"]'
    );

    if (submitButton.disabled) {
        return;
    }

    showMessage(loginMessage, "");

    submitButton.disabled = true;

    const formData = new FormData(loginForm);

    try {
        const token = await getCsrfToken(
            "api/login_csrf.php"
        );

        formData.set("csrf_token", token);

        const response = await fetch("api/login.php", {
            method: "POST",
            body: formData,
            credentials: "same-origin"
        });

        const result = await response.json();

        if (!response.ok) {
            showMessage(
                loginModal.hidden ? portalMessage : loginMessage,
                result.message || "Invalid email or password."
            );

            return;
        }

        loginForm.reset();
        resetPasswordVisibility(loginForm);

        const destination = redirectAfterLogin;

        closeModals();

        await updateAccountNavigation();

        if (!accountName.hidden) {
            accountName.focus();
        }

        if (destination) {
            const session = await getSession();

            if (
                session.authenticated &&
                session.user.role === "resident"
            ) {
                window.location.href = destination;
            }
        }

    } catch (error) {
        console.error(error);

        showMessage(
            loginModal.hidden ? portalMessage : loginMessage,
            "Unable to verify your login. Please try again."
        );

    } finally {
        submitButton.disabled = false;
    }
});

/* Account navigation */

async function updateAccountNavigation() {
    try {
        const data = await getSession();

        if (data.authenticated) {
            openLogin.hidden = true;

            accountName.hidden = false;
            logoutButton.hidden = false;

            accountName.textContent =
                "Hello, " + data.user.first_name;

            if (data.user.role === "resident") {
                accountName.href = "resident_dashboard.php";

                accountName.title = "Go to Resident Dashboard";

                accountName.classList.add(
                    "resident-dashboard-link"
                );

            } else {
                accountName.removeAttribute("href");
                accountName.removeAttribute("title");

                accountName.classList.remove(
                    "resident-dashboard-link"
                );
            }

        } else {
            openLogin.hidden = false;

            accountName.hidden = true;
            logoutButton.hidden = true;

            accountName.textContent = "";

            accountName.removeAttribute("href");
            accountName.removeAttribute("title");

            accountName.classList.remove(
                "resident-dashboard-link"
            );
        }

    } catch (error) {
        console.error(error);
    }
}

/* Logout */

logoutButton.addEventListener("click", async function() {
    if (logoutButton.disabled) {
        return;
    }

    showMessage(portalMessage, "");

    logoutButton.disabled = true;

    try {
        const response = await fetch("api/logout.php", {
            method: "POST",
            credentials: "same-origin"
        });

        if (!response.ok) {
            throw new Error("Logout failed.");
        }

        await updateAccountNavigation();

        openLogin.focus();

        showMessage(
            portalMessage,
            "You have been logged out successfully.",
            true
        );

    } catch (error) {
        console.error(error);

        showMessage(
            portalMessage,
            "Unable to log out. Please try again."
        );

    } finally {
        logoutButton.disabled = false;
    }
});

/* Open resident pages */

async function openResidentPage(destination) {
    const allowedDestinations = [
        "report_incident.php",
        "my_incidents.php"
    ];

    if (!allowedDestinations.includes(destination)) {
        return;
    }

    showMessage(portalMessage, "");

    try {
        const data = await getSession();

        if (
            data.authenticated &&
            data.user.role === "resident"
        ) {
            window.location.href = destination;

        } else {
            redirectAfterLogin = destination;

            openModal(loginModal);
        }

    } catch (error) {
        console.error(error);

        showMessage(
            portalMessage,
            "Unable to verify your session. Please try again."
        );
    }
}

/* Track my report */

const trackMyReport = document.getElementById("track-my-report");

trackMyReport.addEventListener("click", function(event) {
    event.preventDefault();

    openResidentPage("my_incidents.php");
});

/* Report an incident */

const reportIncident = document.getElementById("report-incident");

reportIncident.addEventListener("click", function(event) {
    event.preventDefault();

    openResidentPage("report_incident.php");
});

/* Portal feature cards */

document.querySelectorAll("[data-resident-destination]")
    .forEach(function(card) {

        card.addEventListener("click", function(event) {
            event.preventDefault();

            openResidentPage(
                card.dataset.residentDestination
            );
        });
    });

/* Show or hide password */

document.querySelectorAll(".modal-password-toggle")
    .forEach(function(button) {

        button.addEventListener("click", function() {
            const passwordInput = document.getElementById(
                button.dataset.passwordTarget
            );

            if (!passwordInput) {
                return;
            }

            const isHidden = passwordInput.type === "password";

            passwordInput.type = isHidden ? "text" : "password";

            button.textContent = isHidden ? "Hide" : "Show";

            button.setAttribute(
                "aria-label",
                isHidden ? "Hide password" : "Show password"
            );
        });
    });

/* Initial session check */

updateAccountNavigation();