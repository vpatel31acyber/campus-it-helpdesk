// new_ticket.js - quick client-side check so the user gets instant feedback.
// The server checks everything again, so this is just for convenience.
document.getElementById('ticketForm').addEventListener('submit', function (event) {
    var category = document.getElementById('category_id').value;
    var subject = document.getElementById('subject').value.trim();
    var description = document.getElementById('description').value.trim();
    var ok = true;

    document.getElementById('err-category').textContent = '';
    document.getElementById('err-subject').textContent = '';
    document.getElementById('err-description').textContent = '';

    if (category === '0') {
        document.getElementById('err-category').textContent = 'Please choose a category.';
        ok = false;
    }
    if (subject === '') {
        document.getElementById('err-subject').textContent = 'Please enter a subject.';
        ok = false;
    }
    if (description === '') {
        document.getElementById('err-description').textContent = 'Please describe the problem.';
        ok = false;
    }
    if (!ok) {
        event.preventDefault();
    }
});

// live character counters so nobody hits the limit by surprise
[['subject', 'count-subject'], ['description', 'count-description']].forEach(function (pair) {
    var field = document.getElementById(pair[0]);
    var out = document.getElementById(pair[1]);
    if (!field || !out) { return; }
    function update() { out.textContent = field.value.length + ' / ' + field.maxLength; }
    field.addEventListener('input', update);
    update();
});
