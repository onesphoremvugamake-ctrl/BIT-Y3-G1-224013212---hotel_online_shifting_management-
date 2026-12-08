document.querySelectorAll('[data-password-match]').forEach((form) => {
    const password = form.querySelector('[name="new_password"]')
        || form.querySelector('[name="password"]');
    const confirmation = form.querySelector('[name="confirm_password"]');

    if (!password || !confirmation) {
        return;
    }

    const validatePasswordMatch = () => {
        confirmation.setCustomValidity(
            confirmation.value !== '' && confirmation.value !== password.value
                ? 'Passwords do not match.'
                : ''
        );
    };

    password.addEventListener('input', validatePasswordMatch);
    confirmation.addEventListener('input', validatePasswordMatch);
    form.addEventListener('submit', (event) => {
        validatePasswordMatch();
        if (!confirmation.validity.valid) {
            event.preventDefault();
            confirmation.reportValidity();
        }
    });
});

const staffSearch = document.querySelector('[data-staff-search]');
if (staffSearch) {
    const input = staffSearch.querySelector('#staff-search-input');
    const status = staffSearch.querySelector('[data-search-status]');
    const resultsContainer = staffSearch.querySelector('[data-search-results]');
    let timer;
    let controller;

    const showResults = (members) => {
        const results = document.createDocumentFragment();

        members.forEach((member) => {
            const staffId = Number(member.staff_id);
            if (
                !Number.isSafeInteger(staffId)
                || staffId < 1
                || typeof member.full_name !== 'string'
                || typeof member.role !== 'string'
                || typeof member.email !== 'string'
            ) {
                return;
            }

            const link = document.createElement('a');
            link.className = 'staff-search-result';
            link.href = staffSearch.dataset.editUrl + encodeURIComponent(String(staffId));

            const name = document.createElement('strong');
            name.textContent = member.full_name;
            const details = document.createElement('span');
            details.textContent = `${member.role} · ${member.email}`;
            link.append(name, details);
            results.append(link);
        });

        resultsContainer.replaceChildren(results);
    };

    input.addEventListener('input', () => {
        window.clearTimeout(timer);
        if (controller) {
            controller.abort();
        }

        const query = input.value.trim();
        resultsContainer.replaceChildren();
        if (query.length < 2) {
            status.textContent = 'Type at least two characters to search.';
            return;
        }

        status.textContent = 'Searching…';
        timer = window.setTimeout(async () => {
            controller = new AbortController();
            try {
                const url = `${staffSearch.dataset.endpoint}?${new URLSearchParams({ q: query })}`;
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (!response.ok) {
                    throw new Error(`Staff search failed with status ${response.status}.`);
                }

                const data = await response.json();
                if (!Array.isArray(data.results)) {
                    throw new Error('Staff search returned an invalid response.');
                }

                showResults(data.results);
                status.textContent = data.results.length
                    ? `${data.results.length} matching ${data.results.length === 1 ? 'member' : 'members'}.`
                    : 'No matching members found.';
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }
                status.textContent = 'Staff search is unavailable. Please try again.';
                console.error(error);
            }
        }, 250);
    });
}
