{{-- "Add a row" for a table of repeated inputs: a button with data-add-row="name" shows the first empty row that is kept back (is-spare); when none is, it copies the last row of the table with data-repeat="name", empties it and numbers its fields. --}}
@push('script')
    <script>
        (function () {
            document.querySelectorAll('[data-add-row]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var body = document.querySelector('[data-repeat="' + button.getAttribute('data-add-row') + '"] tbody');
                    var spare = body.querySelector('.is-spare');
                    if (spare) {
                        spare.classList.remove('is-spare');
                        spare.querySelector('input').focus();
                        return;
                    }
                    var next = body.children.length;
                    var row = body.lastElementChild.cloneNode(true);
                    row.querySelectorAll('input, select').forEach(function (field) {
                        field.name = field.name.replace(/\[\d+\]/, '[' + next + ']');
                        if (field.tagName === 'INPUT') { field.value = ''; } else { field.selectedIndex = 0; }
                    });
                    row.querySelectorAll('[data-nothing]').forEach(function (said) { said.textContent = said.getAttribute('data-nothing'); });
                    row.querySelectorAll('details').forEach(function (more) { more.open = false; });
                    row.querySelectorAll('.is-wrong').forEach(function (field) { field.classList.remove('is-wrong'); });
                    row.classList.remove('is-spare');
                    body.appendChild(row);
                    if (window.lavkooPanels && window.lavkooPanels.start) { window.lavkooPanels.start(row); }
                    row.querySelector('input').focus();
                });
            });
        })();
    </script>
@endpush
