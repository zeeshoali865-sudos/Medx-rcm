document.addEventListener("DOMContentLoaded", () => {

    "use strict";

    const form = document.getElementById("assistantForm");

    const input = document.getElementById("assistantInput");

    const messages = document.getElementById(
        "assistantMessages"
    );

    const dataElement = document.getElementById(
        "assistantData"
    );

    if (!form || !input || !messages || !dataElement) {
        return;
    }

    let data;

    try {
        data = JSON.parse(dataElement.textContent);
    } catch (error) {
        return;
    }

    function appendMessage(role, message) {

        const wrapper = document.createElement("div");

        wrapper.className = `ai-message ${role}`;

        const avatar = document.createElement("div");

        avatar.className = "ai-avatar";

        const icon = document.createElement("i");

        icon.setAttribute(
            "data-lucide",
            role === "bot" ? "bot" : "user"
        );

        avatar.appendChild(icon);

        const bubble = document.createElement("div");

        bubble.className = "ai-bubble";

        const name = document.createElement("strong");

        name.textContent =
            role === "bot" ? "MEDX Assistant" : "You";

        const content = document.createElement("p");

        content.textContent = message;

        bubble.appendChild(name);

        bubble.appendChild(content);

        wrapper.appendChild(avatar);

        wrapper.appendChild(bubble);

        messages.appendChild(wrapper);

        messages.scrollTop = messages.scrollHeight;

        if (window.lucide) {
            window.lucide.createIcons();
        }
    }

    function permissionMessage() {

        return "This information is not available under " +
            "your current role permissions.";
    }

    function generateResponse(question) {

        const q = question.toLowerCase().trim();

        if (
            /^(hi|hello|hey|salam|assalamualaikum)[!. ]*$/.test(q)
        ) {

            return "Hello! I am the MEDX Smart RCM Assistant.\n\n" +
                "I can help you review claims, denials, " +
                "financial performance and recommended tasks.";
        }

        if (
            q.includes("what is") ||
            q.includes("explain") ||
            q.includes("define") ||
            q.includes("meaning")
        ) {

            if (q.includes("scrub")) {

                return "Claim scrubbing is the process of " +
                    "validating claim information before submission.\n\n" +
                    "MEDX checks patient information, insurance, " +
                    "provider NPI, diagnosis codes, procedures, " +
                    "financial calculations and duplicate claims.";
            }

            if (q.includes("icd")) {

                return "ICD-10-CM is a diagnosis classification " +
                    "system used in US healthcare.\n\n" +
                    "Diagnosis codes must be supported by " +
                    "the patient's clinical documentation.";
            }

            if (q.includes("cpt") || q.includes("hcpcs")) {

                return "CPT and HCPCS codes describe healthcare " +
                    "procedures, services and supplies.\n\n" +
                    "Use current authorized code references " +
                    "and applicable payer policies.";
            }

            if (q.includes("era") || q.includes("835")) {

                return "ERA stands for Electronic Remittance Advice.\n\n" +
                    "The X12 835 transaction communicates payer " +
                    "adjudication, payments and adjustments.\n\n" +
                    "MEDX currently supports simulated remittance records.";
            }

            if (q.includes("denial")) {

                return "A denial occurs when a payer does not " +
                    "approve payment for a claim or service line.\n\n" +
                    "Review the payer's reason, documentation, " +
                    "correction options and appeal requirements.";
            }

            if (q.includes("eligibility")) {

                return "Eligibility verification checks insurance " +
                    "coverage and benefits for a service date.\n\n" +
                    "Active eligibility does not guarantee payment. " +
                    "MEDX uses simulated eligibility verification.";
            }

            if (
                q.includes("receivable") ||
                /\bar\b/.test(q)
            ) {

                return "Accounts Receivable represents outstanding " +
                    "amounts collectible from insurers or patients.\n\n" +
                    "AR management includes aging analysis, " +
                    "payer follow-ups and balance reconciliation.";
            }

            if (q.includes("npi")) {

                return "NPI stands for National Provider Identifier.\n\n" +
                    "It is a 10-digit identifier used for " +
                    "healthcare providers in the United States.\n\n" +
                    "A valid checksum alone does not verify registration.";
            }

            if (q.includes("rcm")) {

                return "Revenue Cycle Management covers the " +
                    "financial workflow from patient registration " +
                    "and eligibility through claim submission, " +
                    "payment posting and account resolution.";
            }
        }

        if (
            q.includes("task") ||
            q.includes("recommend") ||
            q.includes("priority") ||
            q.includes("improve") ||
            q.includes("today") ||
            q.includes("risk")
        ) {

            if (!data.recommendations.length) {

                return "No applicable recommendations are " +
                    "currently available for your role.\n\n" +
                    "Refresh Intelligence after updating records.";
            }

            return "Here are your current recommended actions:\n\n" +
                data.recommendations.map((item, index) => {

                    return `${index + 1}. ${item.title} ` +
                        `[${item.priority.toUpperCase()}]\n` +
                        `${item.description}\n` +
                        `Action: ${item.action}`;

                }).join("\n\n");
        }

        if (
            q.includes("denial") ||
            q.includes("denied") ||
            q.includes("appeal")
        ) {

            if (!data.denials) {
                return permissionMessage();
            }

            const d = data.denials;

            return "DENIAL INTELLIGENCE REPORT\n\n" +
                `Unresolved denial records: ${d.open}\n` +
                `Urgent appeal deadlines: ${d.urgent}\n` +
                `Due follow-ups: ${d.followups}\n\n` +
                (
                    d.open > 0
                    ? "Recommended action: Review the Denial " +
                      "Intelligence Center and verify payer requirements."
                    : "No unresolved denial records were found."
                );
        }

        if (
            q.includes("claim") ||
            q.includes("submission") ||
            q.includes("scrub")
        ) {

            if (!data.claims) {
                return permissionMessage();
            }

            const c = data.claims;

            return "CLAIM INTELLIGENCE REPORT\n\n" +
                `Total claims: ${c.total}\n` +
                `Submitted claims: ${c.submitted}\n` +
                `Paid claims: ${c.paid}\n` +
                `Ready for submission: ${c.ready}\n` +
                `Needs review: ${c.review}\n` +
                `Draft claims: ${c.draft}\n\n` +
                (
                    c.review > 0
                    ? "Recommended action: Resolve claim " +
                      "validation issues before submission."
                    : "No claims are currently marked as needs review."
                );
        }

        if (
            q.includes("outstanding") ||
            q.includes("aging") ||
            q.includes("receivable") ||
            /\bar\b/.test(q)
        ) {

            if (!data.ar) {
                return permissionMessage();
            }

            const ar = data.ar;

            return "ACCOUNTS RECEIVABLE REPORT\n\n" +
                `Insurance balance: ${ar.insurance}\n` +
                `Patient balance: ${ar.patient}\n` +
                `Outstanding 90+ day claims: ${ar.aged}\n\n` +
                "Review outstanding balances, prioritize " +
                "aged claims and record appropriate follow-ups.";
        }

        if (
            q.includes("financial") ||
            q.includes("health") ||
            q.includes("revenue") ||
            q.includes("payment") ||
            q.includes("collection") ||
            q.includes("score")
        ) {

            if (!data.financial) {
                return permissionMessage();
            }

            const f = data.financial;

            return "FINANCIAL INTELLIGENCE REPORT\n\n" +
                `Total billed: ${f.billed}\n` +
                `Total collected: ${f.paid}\n` +
                `Total adjustments: ${f.adjustments}\n` +
                `Outstanding revenue: ${f.outstanding}\n\n` +
                `Financial health: ${f.score ?? "N/A"}/100\n` +
                `Assessment: ${f.label}\n\n` +
                "This is an internal rule-based tool " +
                "score, not an industry-certified benchmark.";
        }

        if (q.includes("thank")) {

            return "You're welcome! I am available to help " +
                "with your MEDX revenue cycle workflows.";
        }

        return "I could not match that question to my " +
            "configured knowledge or intelligence rules.\n\n" +
            "Try asking:\n" +
            "• Analyze my claims\n" +
            "• Review my denials\n" +
            "• Show financial health\n" +
            "• Show today's tasks\n" +
            "• What is claim scrubbing?\n\n" +
            "I am a rule-based assistant, not a general-purpose AI.";
    }

    function sendQuestion(question) {

        const value = question.trim().slice(0, 250);

        if (!value) {
            return;
        }

        appendMessage("user", value);

        input.value = "";

        appendMessage("bot", generateResponse(value));

        input.focus();
    }

    form.addEventListener("submit", event => {

        event.preventDefault();

        sendQuestion(input.value);
    });

    document.querySelectorAll("[data-question]")
        .forEach(button => {

            button.addEventListener("click", () => {

                sendQuestion(button.dataset.question || "");
            });
        });
});