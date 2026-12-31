/* The kit of the push messages is fetched for whoever allowed messages, once the page has come to rest, and at once where a form signs in with it. Whoever said no
   never fetches it. */
(function () {
    "use strict";

    const { files, topics, logout } = window.lkMessages;
    const allowed = () => "Notification" in window && Notification.permission === "granted";
    const signsIn = Boolean(document.querySelector(".generate-firebase-auth-recaptcha"));
    let fetched = null;

    const script = (src) => new Promise((there) => {
        document.head.append(Object.assign(document.createElement("script"), { src, async: false, onload: there, onerror: there }));
    });
    const kit = () => fetched = fetched || Promise.all([...files.messages.slice(0, 2), ...(signsIn ? files.signIn.slice(0, 1) : []), ...files.messages.slice(2), ...(signsIn ? files.signIn.slice(1) : [])].map(script));
    const subscribe = () => kit().then(() => {
        if (typeof subscribeToNotificationTopics === "function") subscribeToNotificationTopics(topics);
    });
    const atRest = () => {
        if (!("Notification" in window) || Notification.permission === "denied") return;
        Promise.resolve(Notification.requestPermission()).then(() => { if (allowed()) subscribe(); });
    };
    const whenIdle = () => window.requestIdleCallback ? requestIdleCallback(atRest, { timeout: 8000 }) : setTimeout(atRest, 3000);

    if (signsIn) kit();
    document.readyState === "complete" ? whenIdle() : addEventListener("load", whenIdle);

    /* The device stops receiving what is meant for the account that leaves. */
    document.addEventListener("click", (event) => {
        const way = event.target.closest("a[href]");
        if (!way || (way.href !== logout && way.getAttribute("href") !== logout) || !allowed()) return;
        event.preventDefault();
        const cleared = kit().then(() => typeof clearFcmToken === "function" && clearFcmToken());
        Promise.race([cleared, new Promise((late) => setTimeout(late, 5000))]).finally(() => { location.href = logout; });
    });
})();
