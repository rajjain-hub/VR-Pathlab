
const reviewButton = document.getElementById("continuepayment");
const bookingForm = document.querySelector(".bookingform");
const paymentSummary = document.getElementById("paymentsummary");

const testType = document.getElementById("testtype");
const testName = document.getElementById("testname");
const collection = document.getElementById("collection");

// ========================================
// TESTS AND PACKAGES WITH PRICES
// ========================================

const testOptions = {
    packages: {
        "Basic Health Checkup": 999,
        "Advanced Health Checkup": 1499,
        "Comprehensive Health Checkup": 2499,
        "Premium Health Checkup": 3999,
        "Full Body Checkup": 5499,
        "Liver & Kidney Health Checkup": 6999,
        "Cardiac Health Checkup": 7999,
        "Senior Citizen Health Checkup": 9999
    },

    individual: {
        "Complete Blood Count (CBC)": 250,
        "Hemoglobin (Hb)": 100,
        "Blood Sugar - Fasting": 100,
        "Blood Sugar - PP": 100,
        "HbA1c": 400,
        "Liver Function Test (LFT)": 600,
        "Kidney Function Test (KFT)": 550,
        "Lipid Profile": 450,
        "Thyroid Profile (T3, T4, TSH)": 500,
        "TSH": 300,
        "C-Reactive Protein (CRP)": 400,
        "ESR": 200,
        "Serum Creatinine": 200,
        "Uric Acid": 200,
        "Serum Calcium": 250,
        "Serum Iron": 350,
        "Vitamin B12": 700,
        "Vitamin D (25-OH)": 900,
        "Urine Routine Examination": 150,
        "Electrolytes": 500
    },

    categories: {
        "Blood Tests": 899,
        "Diabetes Tests": 599,
        "Liver Tests": 999,
        "Kidney Tests": 899,
        "Thyroid Tests": 799,
        "Vitamin & Mineral Tests": 1599,
        "Heart & Lipid Tests": 699,
        "Urine Tests": 499
    }
};

// ========================================
// DATABASE-CONNECTED BOOKING PRICES
// ========================================

// Booking prices supplied by booking.php take priority
// over the legacy list.

const bookingPriceData = document.getElementById("booking-price-data");

if (bookingPriceData) {
    try {
        const liveOptions = JSON.parse(bookingPriceData.textContent);

        for (const type of ["packages", "individual", "categories"]) {
            const values = liveOptions[type];

            if (
                !values ||
                typeof values !== "object" ||
                Array.isArray(values)
            ) {
                throw new Error("Invalid booking price data");
            }

            for (const price of Object.values(values)) {
                if (
                    typeof price !== "number" ||
                    !Number.isFinite(price) ||
                    price < 0
                ) {
                    throw new Error("Invalid booking price");
                }
            }
        }

        for (const type of ["packages", "individual", "categories"]) {
            testOptions[type] = liveOptions[type];
        }

    } catch (error) {
        console.error("Booking prices could not be loaded:", error);

        // Do not offer outdated hardcoded prices.
        for (const type of ["packages", "individual", "categories"]) {
            testOptions[type] = {};
        }
    }
}

// ========================================
// BOOKING PAGE
// ========================================

if (
    bookingForm &&
    reviewButton &&
    paymentSummary &&
    testType &&
    testName &&
    collection
) {

    function hideOldSummary() {
        paymentSummary.hidden = true;
    }

    function updateTestNames() {
        const selectedType = testType.value;
        const available = testOptions[selectedType] || {};

        testName.replaceChildren(
            new Option("Select Test or Package Name", "")
        );

        Object.keys(available).forEach(function (name) {
            testName.add(new Option(name, name));
        });

        testName.disabled = !selectedType;
        testName.required = true;

        hideOldSummary();
    }

    function updateCollection() {
        hideOldSummary();

        const address = document.getElementById("address");

        if (!address) return;

        const addressGroup = address.closest(".formgroup");

        if (!addressGroup) return;

        if (collection.value === "home") {
            addressGroup.hidden = false;
            address.required = true;
        } else {
            addressGroup.hidden = true;
            address.required = false;
            address.value = "";
        }
    }

    testType.addEventListener("change", updateTestNames);
    collection.addEventListener("change", updateCollection);

    bookingForm.addEventListener("input", hideOldSummary);
    bookingForm.addEventListener("change", hideOldSummary);

    updateTestNames();
    updateCollection();

    // BOOKING DATE VALIDATION

    const dateInput = document.getElementById("date");

    if (dateInput) {
        const today = new Date();

        const localToday = new Date(
            today.getTime() - today.getTimezoneOffset() * 60000
        ).toISOString().split("T")[0];

        dateInput.min = localToday;

        dateInput.addEventListener("change", function () {
            if (!dateInput.value) return;

            const selectedDate = new Date(
                dateInput.value + "T00:00:00"
            );

            if (selectedDate.getDay() === 0) {
                alert(
                    "VR Pathlabs is closed on Sundays. " +
                    "Please select another date."
                );

                dateInput.value = "";
            }
        });
    }

    bookingForm.addEventListener("submit", function (event) {
        event.preventDefault();
    });

    // STEP 2: REVIEW PAYMENT DETAILS

    reviewButton.addEventListener("click", function () {

        if (
            !testType.value ||
            !testName.value ||
            testOptions[testType.value]?.[testName.value] === undefined
        ) {
            paymentSummary.hidden = true;
            bookingForm.reportValidity();
            return;
        }

        const selectedDateValue =
            document.getElementById("date")?.value;

        const selectedDate = selectedDateValue
            ? new Date(selectedDateValue + "T00:00:00")
            : null;

        const today = new Date();
        today.setHours(0, 0, 0, 0);

        if (
            !selectedDate ||
            Number.isNaN(selectedDate.getTime()) ||
            selectedDate < today ||
            selectedDate.getDay() === 0
        ) {
            paymentSummary.hidden = true;

            alert(
                "Choose a valid date (Monday to Saturday, not in the past)."
            );

            return;
        }

        if (!bookingForm.reportValidity()) {
            paymentSummary.hidden = true;
            return;
        }

        const type = testType.value;
        const name = testName.value;
        const price = testOptions[type][name];

        const patients = Number(
            document.getElementById("patients").value
        );

        if (
            !Number.isInteger(patients) ||
            patients < 1 ||
            !Number.isFinite(price)
        ) {
            paymentSummary.hidden = true;

            alert(
                "Please select a valid test and number of patients."
            );

            return;
        }

        const testAmount = price * patients;
        const isHomeVisit = collection.value === "home";
        const homeVisitCharge = isHomeVisit ? 50 : 0;

        const homeVisitRow =
            document.getElementById("homeVisitRow");

        if (homeVisitRow) {
            homeVisitRow.hidden = !isHomeVisit;
        }

        const paymentMethod =
            document.getElementById("paymentmethod");

        if (paymentMethod) {
            paymentMethod.textContent = isHomeVisit
                ? "Pay During Home Visit"
                : "Pay at Centre";
        }

        const totalAmount = testAmount + homeVisitCharge;

        const formatAmount = amount =>
            amount.toLocaleString("en-IN");

        document.getElementById("testName").textContent = name;

        document.getElementById("packageName").textContent =
            testType.options[testType.selectedIndex].text;

        document.getElementById("paymentpatients").textContent =
            patients;

        document.getElementById("testamount").textContent =
            formatAmount(testAmount);

        document.getElementById("visitcharge").textContent =
            formatAmount(homeVisitCharge);

        document.getElementById("totalamount").textContent =
            formatAmount(totalAmount);

        paymentSummary.hidden = false;

        paymentSummary.scrollIntoView({
            behavior: "smooth"
        });
    });

    // STEP 3: PREVIEW BOOKING

    const confirmButton =
        document.getElementById("confirmbooking");

    if (confirmButton) {
        confirmButton.addEventListener("click", function () {

            const dateInput = document.getElementById("date");

            const selectedDate = dateInput?.value
                ? new Date(dateInput.value + "T00:00:00")
                : null;

            const today = new Date();
            today.setHours(0, 0, 0, 0);

            if (
                !selectedDate ||
                Number.isNaN(selectedDate.getTime()) ||
                selectedDate < today ||
                selectedDate.getDay() === 0
            ) {
                alert(
                    "Please select a valid booking date (Monday to Saturday, not in the past)."
                );

                paymentSummary.hidden = true;
                return;
            }

            if (!bookingForm.reportValidity()) {
                paymentSummary.hidden = true;
                return;
            }

            if (paymentSummary.hidden) {
                alert(
                    "Please review your payment details first."
                );

                return;
            }

            const details = {
                fullname:
                    document.getElementById("fullname").value,

                test: testName.value,

                patients:
                    document.getElementById("patients").value,

                collection:
                    collection.options[collection.selectedIndex].text,

                date:
                    document.getElementById("date").value,

                time:
                    document.getElementById("time").value,

                total:
                    document.getElementById("totalamount").textContent
            };

            sessionStorage.setItem(
                "vrBookingPreview",
                JSON.stringify(details)
            );

            window.location.href = "confirmation.php";
        });
    }
}

// ========================================
// TIME AVAILABILITY ALERT
// ========================================

let timeAlertShown = false;

function showTimeAlert() {
    if (!timeAlertShown) {
        alert(
            "Dear Customer,\n\n" +
            "Test and sample collection services are available " +
            "between 10:00 AM and 5:00 PM.\n\n" +
            "Please select a time within these hours."
        );

        timeAlertShown = true;
    }
}

// ========================================
// CONFIRMATION PAGE
// ========================================

const preview = document.getElementById("bookingpreview");

if (preview) {
    let details = null;

    try {
        details = JSON.parse(
            sessionStorage.getItem("vrBookingPreview")
        );
    } catch (error) {
        details = null;
    }

    if (details && details.fullname && details.test) {
        const fields = {
            previewname: details.fullname,
            previewtest: details.test,
            previewpatients: details.patients,
            previewcollection: details.collection,
            previewdate: details.date,
            previewtime: details.time,
            previewtotal: details.total
        };

        Object.entries(fields).forEach(function ([id, value]) {
            const element = document.getElementById(id);

            if (element) {
                element.textContent = value || "-";
            }
        });

        preview.hidden = false;

        sessionStorage.removeItem("vrBookingPreview");
    } else {
        const missing = document.getElementById("previewmissing");

        if (missing) {
            missing.hidden = false;
        }
    }
}

// ========================================
// SIGNUP PASSWORD VALIDATION
// ========================================

const signupForm = document.querySelector(".loginform");
const signupPassword = document.getElementById("signuppassword");
const confirmPassword = document.getElementById("confirmpassword");

if (signupForm && signupPassword && confirmPassword) {
    signupForm.addEventListener("submit", function (event) {
        event.preventDefault();

        if (signupPassword.value !== confirmPassword.value) {
            confirmPassword.setCustomValidity(
                "Passwords do not match"
            );

            confirmPassword.reportValidity();
            return;
        }

        confirmPassword.setCustomValidity("");

        alert(
            "Signup form validated successfully! This is a demo."
        );
    });

    confirmPassword.addEventListener("input", function () {
        confirmPassword.setCustomValidity("");
    });

    signupPassword.addEventListener("input", function () {
        confirmPassword.setCustomValidity("");
    });
}

// ========================================
// LOGIN FORM
// ========================================

const loginForm = document.getElementById("loginform");

if (loginForm) {
    loginForm.addEventListener("submit", function (event) {
        event.preventDefault();

        alert(
            "Login form submitted! This is a demo."
        );
    });
}

// ========================================
// CONTACT FORM VALIDATION
// ========================================

const contactForm = document.getElementById("contactform");

if (contactForm) {
    contactForm.addEventListener("submit", function (event) {
        event.preventDefault();

        alert(
            "Enquiry form submitted! This is a demo."
        );
    });
}

// ========================================
// TEST SEARCH
// ========================================

const testSearch = document.getElementById("testsearch");
const searchButton = document.getElementById("searchbutton");

if (testSearch && searchButton) {
    testSearch.addEventListener("keydown", function (event) {
        if (event.key === "Enter") {
            event.preventDefault();
            searchButton.click();
        }
    });

    searchButton.addEventListener("click", function () {
        const searchText = testSearch.value.trim().toLowerCase();

        const rows = [
            ...document.querySelectorAll(
                ".individualtests tbody tr"
            ),
            ...document.querySelectorAll(
                ".testcategories tbody tr"
            ),
            ...document.querySelectorAll(
                ".packagedetails"
            )
        ];

        rows.forEach(function (row) {
            row.classList.remove("search-highlight");
        });

        if (searchText === "") {
            alert(
                "Please enter a test, category, or package name"
            );

            return;
        }

        let found = false;

        for (let row of rows) {
            const content = row.classList.contains("packagedetails")
                ? row.querySelector("h2").textContent.toLowerCase()
                : row.textContent.toLowerCase();

            if (content.includes(searchText)) {
                if (row.classList.contains("packagedetails")) {
                    window.location.hash = row.id;
                }

                row.scrollIntoView({
                    behavior: "smooth",
                    block: "start"
                });

                row.classList.add("search-highlight");
                found = true;
                break;
            }
        }

        if (!found) {
            alert(
                "No matching test, category, or package found"
            );
        }
    });
}

// ========================================
// HEALTH PACKAGE SLIDER
// ========================================

const packageSlider = document.getElementById("packageSlider");
const prevSlide = document.getElementById("prevslide");
const nextSlide = document.getElementById("nextslide");

if (packageSlider && prevSlide && nextSlide) {

    function movePackageSlide(direction) {
        const slide = packageSlider.querySelector(".packageslide");

        if (!slide) return;

        const sliderStyles = window.getComputedStyle(packageSlider);

        const gap = parseFloat(
            sliderStyles.columnGap || sliderStyles.gap
        ) || 0;

        const distance =
            slide.getBoundingClientRect().width + gap;

        packageSlider.scrollBy({
            left: direction * distance,
            behavior: "smooth"
        });
    }

    nextSlide.addEventListener("click", function () {
        movePackageSlide(1);
    });

    prevSlide.addEventListener("click", function () {
        movePackageSlide(-1);
    });
}

const homePackageSlider = document.getElementById("homePackageSlider");
const homePrevPackage = document.getElementById("homePrevPackage");
const homeNextPackage = document.getElementById("homeNextPackage");

if (homePackageSlider && homePrevPackage && homeNextPackage) {
    function moveHomePackage(direction) {
        const card = homePackageSlider.querySelector(".vr-package-card");
        if (!card) return;
        const styles = window.getComputedStyle(homePackageSlider);
        const gap = parseFloat(styles.columnGap || styles.gap) || 22;
        const distance = card.getBoundingClientRect().width + gap;
        homePackageSlider.scrollBy({
            left: direction * distance,
            behavior: "smooth"
        });
    }

    homeNextPackage.addEventListener("click", function () {
        moveHomePackage(1);
    });

    homePrevPackage.addEventListener("click", function () {
        moveHomePackage(-1);
    });
}

// ========================================
// POPULAR SEARCHES
// ========================================

const popularSearches = document.querySelectorAll(
    ".popularsearches a[data-search]"
);

popularSearches.forEach(function (link) {
    link.addEventListener("click", function (event) {
        event.preventDefault();

        const searchText = link.dataset.search;
        const searchInput = document.getElementById("testsearch");
        const searchButton = document.getElementById("searchbutton");

        if (searchInput && searchButton) {
            searchInput.value = searchText;
            searchButton.click();
        }
    });
});

// ========================================
// PASSWORD VISIBILITY
// ========================================

function togglePassword(inputId) {
    const password = document.getElementById(inputId);

    if (!password) return;

    password.type =
        password.type === "password" ? "text" : "password";

    const toggle = password
        .closest(".password-wrapper")
        ?.querySelector(".toggle-password");

    if (toggle) {
        toggle.setAttribute(
            "aria-label",
            password.type === "password"
                ? "Show password"
                : "Hide password"
        );

        toggle.setAttribute(
            "aria-pressed",
            password.type === "text" ? "true" : "false"
        );
    }
}
