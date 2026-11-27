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
