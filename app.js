const service = document.querySelector('#service');
const date = document.querySelector('#date');
const carType = document.querySelector('#carType');
const carTypeField = document.querySelector('#carTypeField');
const wheelSize = document.querySelector('#wheelSize');
const wheelSizeField = document.querySelector('#wheelSizeField');
const days = document.querySelector('#days');
const daysMessage = document.querySelector('#daysMessage');
const slots = document.querySelector('#slots');
const message = document.querySelector('#message');
const selectedTime = document.querySelector('#selectedTime');
const form = document.querySelector('#bookingForm');
const submitButton = document.querySelector('#submitButton');
const bookingMessage = document.querySelector('#bookingMessage');
let chosenSlot = null;
let requestNumber = 0;

function needs() {
    const option = service.selectedOptions[0];
    return { car: option?.dataset.car === '1', wheel: option?.dataset.wheel === '1' };
}

function updateDependencies() {
    const n = needs();
    carTypeField.hidden = !n.car;
    wheelSizeField.hidden = !n.wheel;
    if (!n.car) {
        carType.value = '';
    }
    if (!n.wheel) {
        wheelSize.value = '';
    }
}

async function loadSlots() {
    const currentRequest = ++requestNumber;
    slots.replaceChildren(); 
    chosenSlot = null;
    selectedTime.textContent = 'Nie wybrano terminu.';
    if (!date.value || !service.value) {
        message.textContent = 'Wybierz usługę i dzień wizyty.';
        return;
    }
    const n = needs();
    if (n.car && !carType.value) {
        message.textContent = 'Wybierz rodzaj auta.';
        return;
    }
    if (n.wheel && !wheelSize.value) {
        message.textContent = 'Wybierz rozmiar kół.';
        return;
    }
    message.textContent = 'Ładowanie terminów...';
    try {
        const params = new URLSearchParams({ service_id: service.value, date: date.value });
        if (n.car) {
            params.set('car_type_id', carType.value);
        }
        if (n.wheel) {
            params.set('wheel_size_id', wheelSize.value);
        }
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
        message.textContent = `Czas usługi: ${data.flatMap(group => group.slots)[0].duration} min. Wybierz godzinę wizyty:`;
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
                    button.type = 'button'; 
                    button.className = 'slot';
                    button.textContent = `${slot.start}–${slot.end}`;
                    button.addEventListener('click', () => {
                        chosenSlot = { ...slot, workstation_id: group.workstation_id, workstation_name: group.name };
                        slots.querySelectorAll('.slot').forEach(item => item.classList.remove('selected'));
                        button.classList.add('selected');
                        selectedTime.textContent = `Wybrano: ${date.value}, godz. ${slot.start}–${slot.end} (${group.name}).`;
                        bookingMessage.textContent = '';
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
            button.type = 'button';
            button.className = 'day';
            const dow = document.createElement('span');
            dow.className = 'dow';
            dow.textContent = day.toLocaleDateString('pl-PL', { weekday: 'long' });
            const dm = document.createElement('span');
            dm.textContent = day.toLocaleDateString('pl-PL', { day: 'numeric', month: 'short' });
            button.append(dow, dm);
            button.addEventListener('click', () => {
                days.querySelectorAll('.day').forEach(item => item.classList.remove('selected'));
                button.classList.add('selected');
                date.value = iso;
                bookingMessage.textContent = '';
                loadSlots();
            });
            days.appendChild(button);
        });
    } catch (error) {
        daysMessage.textContent = error.message;
    }
}

service.addEventListener('change', () => { updateDependencies(); loadSlots(); });
carType.addEventListener('change', loadSlots);
wheelSize.addEventListener('change', loadSlots);
form.addEventListener('submit', async event => {
    event.preventDefault(); bookingMessage.textContent = '';
    if (!date.value) {
        bookingMessage.textContent = 'Najpierw wybierz datę wizyty.';
        return;
    }
    if (!chosenSlot) {
        bookingMessage.textContent = 'Najpierw wybierz dostępną godzinę.';
        return;
    }
    const payload = { service_id: service.value, workstation_id: chosenSlot.workstation_id, car_type_id: needs().car ? carType.value : null, wheel_size_id: needs().wheel ? wheelSize.value : null, date: date.value, time: chosenSlot.start, first_name: form.elements.first_name.value.trim(), last_name: form.elements.last_name.value.trim(), customer_email: form.elements.customer_email.value.trim() };
    submitButton.disabled = true; submitButton.textContent = 'Zapisywanie...';
    try {
        const response = await fetch('book.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': form.dataset.csrf }, body: JSON.stringify(payload) });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.error || 'Nie udało się zapisać rezerwacji.');
        }
        if (!form.elements.first_name.readOnly) {
            form.elements.first_name.value = '';
            form.elements.last_name.value = '';
            form.elements.customer_email.value = '';
        }
        bookingMessage.textContent = `Rezerwacja zapisana. Termin: ${result.start}–${result.end} (${result.workstation}).`;
        await loadSlots();
    } catch (error) {
        bookingMessage.textContent = error.message;
        await loadSlots();
    }
    finally { submitButton.disabled = false; submitButton.textContent = 'Zarezerwuj wizytę'; }
});
updateDependencies();
loadDays();
loadSlots();
