const root = document.querySelector('#reschedule');
const appointmentId = Number(root.dataset.id);
const csrf = root.dataset.csrf;
const days = document.querySelector('#days');
const daysMessage = document.querySelector('#daysMessage');
const slots = document.querySelector('#slots');
const message = document.querySelector('#message');
const selectedTime = document.querySelector('#selectedTime');
const submitButton = document.querySelector('#submitButton');
const resultMessage = document.querySelector('#resultMessage');
let chosenDate = null;
let chosenSlot = null;
let requestNumber = 0;

async function loadSlots() {
    const currentRequest = ++requestNumber;
    slots.replaceChildren(); chosenSlot = null;
    selectedTime.textContent = 'Nie wybrano terminu.';
    if (!chosenDate) {
        message.textContent = 'Wybierz dzień wizyty.';
        return;
    }
    message.textContent = 'Ładowanie terminów...';
    try {
        const params = new URLSearchParams({ date: chosenDate, reschedule_id: appointmentId });
        const response = await fetch(`api.php?${params}`);
        const data = await response.json();
        if (currentRequest !== requestNumber) {
            return;
        }
        if (!response.ok || !Array.isArray(data)) {
            throw new Error(data.error || 'Nie udało się pobrać terminów.');
        }
        if (!data.some(group => group.slots.length > 0)) {
            message.textContent = 'Brak wolnych terminów.';
            return;
        }
        message.textContent = `Czas wizyty: ${data.flatMap(group => group.slots)[0].duration} min. Wybierz godzinę:`;
        data.forEach(group => {
            const section = document.createElement('div');
            section.className = 'station';
            const title = document.createElement('h3');
            title.className = 'station-title';
            title.textContent = group.name;
            section.appendChild(title);
            if (group.slots.length === 0) {
                const empty = document.createElement('p');
                empty.className = 'station-empty';
                empty.textContent = 'Brak wolnych terminów.';
                section.appendChild(empty);
            } else {
                const grid = document.createElement('div');
                grid.className = 'slots';
                group.slots.forEach(slot => {
                    const button = document.createElement('button');
                    button.type = 'button'; button.className = 'slot';
                    button.textContent = `${slot.start}–${slot.end}`;
                    button.addEventListener('click', () => {
                        chosenSlot = { ...slot, workstation_id: group.workstation_id };
                        slots.querySelectorAll('.slot').forEach(item => item.classList.remove('selected'));
                        button.classList.add('selected');
                        selectedTime.textContent = `Wybrano: ${chosenDate}, godz. ${slot.start}–${slot.end} (${group.name}).`;
                        resultMessage.textContent = '';
                    });
                    grid.appendChild(button);
                });
                section.appendChild(grid);
            }
            slots.appendChild(section);
        });
    } catch (error) {
        if (currentRequest !== requestNumber) {
            return;
        }
        message.textContent = error.message;
    }
}

async function loadDays() {
    daysMessage.textContent = 'Ładowanie dostępnych dni...';
    try {
        const response = await fetch('api.php?days=1');
        const data = await response.json();
        if (!response.ok || !Array.isArray(data)) {
            throw new Error(data.error || 'Nie udało się pobrać dni.');
        }
        days.replaceChildren();
        if (data.length === 0) { 
            daysMessage.textContent = 'Brak dostępnych dni do rezerwacji.';
            return;
        }
        daysMessage.textContent = '';
        data.forEach(iso => {
            const [y, m, d] = iso.split('-').map(Number);
            const day = new Date(y, m - 1, d);
            const button = document.createElement('button');
            button.type = 'button'; button.className = 'day';
            const dow = document.createElement('span');
            dow.className = 'dow';
            dow.textContent = day.toLocaleDateString('pl-PL', { weekday: 'long' });
            const dm = document.createElement('span');
            dm.textContent = day.toLocaleDateString('pl-PL', { day: 'numeric', month: 'short' });
            button.append(dow, dm);
            button.addEventListener('click', () => {
                days.querySelectorAll('.day').forEach(item => item.classList.remove('selected'));
                button.classList.add('selected');
                chosenDate = iso;
                resultMessage.textContent = '';
                loadSlots();
            });
            days.appendChild(button);
        });
    } catch (error) {
        daysMessage.textContent = error.message;
    }
}

submitButton.addEventListener('click', async () => {
    resultMessage.textContent = '';
    if (!chosenDate) {
        resultMessage.textContent = 'Najpierw wybierz dzień.';
        return;
    }
    if (!chosenSlot) {
        resultMessage.textContent = 'Najpierw wybierz dostępną godzinę.';
        return;
    }
    submitButton.disabled = true;
    try {
        const response = await fetch('reschedule.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ appointment_id: appointmentId, workstation_id: chosenSlot.workstation_id, date: chosenDate, time: chosenSlot.start })
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.error || 'Nie udało się zmienić terminu.');
        }
        window.location.href = 'account.php';
    } catch (error) {
        resultMessage.textContent = error.message;
        submitButton.disabled = false;
        await loadSlots();
    }
});
loadDays();
loadSlots();
