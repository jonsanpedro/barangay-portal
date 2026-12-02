const adminForm = document.getElementById("admin-login-form");
const loginMessage = document.getElementById("login-message");
const loginButton = document.getElementById("login-button");

adminForm.addEventListener("submit", async function (event) {

    event.preventDefault();

    if (loginButton.disabled) return;

    loginMessage.textContent = "";
    loginButton.disabled = true;

    let loginSuccessful = false;

    try {

        const response = await fetch("api/admin_login.php", {
            method: "POST",
            body: new FormData(adminForm),
            credentials: "same-origin",
            cache: "no-store"
        });

        const result = await response.json();

        if (!response.ok || !result.success) {

            loginMessage.textContent =
                result.message || "Login failed. Please try again.";

            return;
        }

        loginSuccessful = true;

        window.location.href = "admin_dashboard.php";

    } catch (error) {

        console.error("Login error:", error);

        loginMessage.textContent =
            "Unable to connect to the login server.";

    } finally {

        if (!loginSuccessful) {
            loginButton.disabled = false;
        }
    }
});