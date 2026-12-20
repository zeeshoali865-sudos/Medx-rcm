document.addEventListener("DOMContentLoaded", () => {

    const dob =
        document.getElementById("date_of_birth");

    const ageField =
        document.getElementById("patientAge");

    function calculateAge() {

        if (!dob || !ageField) return;

        if (!dob.value) {
            ageField.value = "";
            return;
        }

        const parts = dob.value
            .split("-")
            .map(Number);

        const [year, month, day] = parts;

        const todayParts =
            new Intl.DateTimeFormat("en-US", {
                timeZone: "America/New_York",
                year: "numeric",
                month: "numeric",
                day: "numeric"
            }).formatToParts(new Date());

        const current = {};

        todayParts.forEach(part => {

            if (part.type !== "literal") {

                current[part.type] =
                    Number(part.value);

            }

        });

        let age = current.year - year;

        if (
            current.month < month ||
            (
                current.month === month &&
                current.day < day
            )
        ) {
            age--;
        }

        ageField.value =
            age >= 0 ? age + " years" : "";

    }

    dob?.addEventListener(
        "change",
        calculateAge
    );

    calculateAge();

});