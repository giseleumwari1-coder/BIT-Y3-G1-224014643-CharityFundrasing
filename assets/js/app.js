document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll("form[data-confirm]").forEach((form) => {
        form.addEventListener("submit", (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });

    const search = document.getElementById("campaign-search");
    const list = document.getElementById("campaign-list");
    const status = document.getElementById("search-status");

    if (!search || !list || !status) {
        return;
    }

    let timer;
    let controller;
    let requestNumber = 0;

    const makeElement = (tag, className, text) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    };

    const renderCampaigns = (campaigns) => {
        list.replaceChildren();
        if (campaigns.length === 0) {
            const empty = makeElement("div", "empty-state");
            empty.append(
                makeElement("span", "", "✳"),
                makeElement("h3", "", "No matching campaigns"),
                makeElement("p", "", "Try another search or check back later.")
            );
            list.append(empty);
            return;
        }

        const isSignedIn = document.querySelector(".nav-user") !== null;
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        campaigns.forEach((campaign) => {
            const raised = Number(campaign.raised_amount);
            const target = Number(campaign.target_amount);
            const progress = target > 0 ? Math.min(100, (raised / target) * 100) : 0;
            const card = makeElement("article", "campaign-card");
            const image = makeElement("div", "campaign-image");
            const photo = document.createElement("img");
            const title = campaign.title.toLowerCase();
            photo.src = title.includes("orphan") || title.includes("child")
                ? "assets/images/orphan-support.jpg"
                : title.includes("classroom") || title.includes("school") || title.includes("education")
                ? "assets/images/classroom.jpg"
                : title.includes("garden") || title.includes("plant")
                    ? "assets/images/community-garden.jpg"
                    : title.includes("meal") || title.includes("food")
                        ? "assets/images/community-meal.jpg"
                        : "assets/images/community-support.jpg";
            photo.alt = campaign.title;
            image.append(photo, makeElement("span", "campaign-tag", campaign.charity_name));
            const body = makeElement("div", "campaign-body");
            body.append(makeElement("h3", "", campaign.title));
            const track = makeElement("div", "progress-track");
            track.setAttribute("aria-label", `${Math.round(progress)}% funded`);
            const progressBar = document.createElement("span");
            progressBar.style.width = `${progress.toFixed(2)}%`;
            track.append(progressBar);
            body.append(track);

            const totals = makeElement("div", "campaign-totals");
            totals.append(
                makeElement("strong", "", `$${raised.toFixed(2)}`),
                makeElement("span", "", `of $${target.toFixed(2)}`)
            );
            body.append(totals);
            const endDate = new Date(`${campaign.end_date}T00:00:00`);
            body.append(makeElement("p", "campaign-deadline", `Ends ${endDate.toLocaleDateString(undefined, {
                month: "short", day: "numeric", year: "numeric"
            })}`));

            if (isSignedIn) {
                const form = makeElement("form", "donate-inline");
                form.method = "post";
                form.append(
                    hiddenInput("csrf_token", csrfToken),
                    hiddenInput("action", "donate"),
                    hiddenInput("campaign_id", campaign.campaign_id)
                );
                const label = makeElement("label", "sr-only", `Donation amount for ${campaign.title}`);
                label.htmlFor = `amount-${campaign.campaign_id}`;
                const currency = makeElement("span", "currency", "$");
                const amount = document.createElement("input");
                amount.id = `amount-${campaign.campaign_id}`;
                amount.name = "amount";
                amount.type = "number";
                amount.min = "0.01";
                amount.step = "0.01";
                amount.placeholder = "Amount";
                amount.required = true;
                const give = makeElement("button", "button button-small", "Give");
                give.type = "submit";
                form.append(label, currency, amount, give);
                body.append(form);
            } else {
                const signIn = makeElement("a", "text-link", "Sign in to support this cause →");
                signIn.href = "index.php?view=login";
                body.append(signIn);
            }
            card.append(image, body);
            list.append(card);
        });
    };

    function hiddenInput(name, value) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = value;
        return input;
    }

    search.addEventListener("input", () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(async () => {
            if (controller) controller.abort();
            controller = new AbortController();
            const thisRequest = ++requestNumber;
            status.textContent = "Searching campaigns…";
            search.setAttribute("aria-busy", "true");
            try {
                const url = new URL("index.php", window.location.href);
                url.searchParams.set("api", "campaigns");
                url.searchParams.set("q", search.value.trim());
                const response = await fetch(url, {
                    headers: { Accept: "application/json" },
                    signal: controller.signal
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message || "Search could not be completed.");
                if (thisRequest !== requestNumber) return;
                renderCampaigns(result.data);
                status.textContent = `${result.meta.count} campaign${result.meta.count === 1 ? "" : "s"} found`;
            } catch (error) {
                if (error.name !== "AbortError" && thisRequest === requestNumber) {
                    status.textContent = "Campaign search is unavailable. Please try again.";
                }
            } finally {
                if (thisRequest === requestNumber) search.removeAttribute("aria-busy");
            }
        }, 250);
    });
});
