document.addEventListener('DOMContentLoaded', () => {
    const API_URL = '/api/users';
    const userTableBody = document.getElementById('user-table-body');
    const createUserForm = document.getElementById('createUserForm');
    const formErrors = document.getElementById('form-errors');
    const paginationLinks = document.getElementById('pagination-links');
    const sortableHeaders = document.querySelectorAll('[data-sort]');

    let sortState = {
        by: 'images_count',
        dir: 'desc'
    };

    let editState = {
        isEditing: false,
        userId: null
    };

    // --- FETCHING DATA ---
    async function fetchUsers(url) {
        const finalUrl = new URL(url || window.location.origin + API_URL);
        finalUrl.searchParams.set('sort_by', sortState.by);
        finalUrl.searchParams.set('sort_dir', sortState.dir);

        try {
            const response = await fetch(finalUrl);
            if (!response.ok) throw new Error('Network response was not ok');
            const result = await response.json();
            renderUsers(result.data);
            renderPagination(result);
            updateSortVisuals();
        } catch (error) {
            console.error('Error fetching users:', error);
            userTableBody.innerHTML = '<tr><td colspan="4" class="text-center text-danger">Failed to load users.</td></tr>';
        }
    }

    // --- RENDERING --- 
    function renderUsers(users) {
        userTableBody.innerHTML = '';
        if (users.length === 0) {
            userTableBody.innerHTML = '<tr><td colspan="4" class="text-center">No users found.</td></tr>';
            return;
        }
        users.forEach(user => {
            const row = document.createElement('tr');
            row.innerHTML = `
                <td>${user.name}</td>
                <td>${user.city}</td>
                <td>${user.images_count}</td>
                <td>
                    <button class="btn btn-sm btn-primary edit-btn" data-id="${user.id}" data-name="${user.name}" data-city="${user.city}">Edit</button>
                    <button class="btn btn-sm btn-danger delete-btn" data-id="${user.id}">Delete</button>
                </td>
            `;
            userTableBody.appendChild(row);
        });
    }

    function renderPagination(result) {
        paginationLinks.innerHTML = '';
        if (!result.links || result.links.length < 3) return;
        const nav = document.createElement('ul');
        nav.className = 'pagination';
        result.links.forEach(link => {
            const li = document.createElement('li');
            li.className = `page-item ${link.active ? 'active' : ''} ${!link.url ? 'disabled' : ''}`;
            const a = document.createElement('a');
            a.className = 'page-link';
            a.href = link.url || '#';
            a.innerHTML = link.label;
            if (link.url) {
                a.addEventListener('click', (e) => {
                    e.preventDefault();
                    fetchUsers(link.url);
                });
            }
            li.appendChild(a);
            nav.appendChild(li);
        });
        paginationLinks.appendChild(nav);
    }

    function updateSortVisuals() {
        sortableHeaders.forEach(header => {
            header.innerHTML = header.innerHTML.replace(/ (↑|↓)$/, '');
            if (header.dataset.sort === sortState.by) {
                header.innerHTML += sortState.dir === 'asc' ? ' ↑' : ' ↓';
            }
        });
    }

    // --- EVENT LISTENERS ---
    sortableHeaders.forEach(header => {
        header.addEventListener('click', () => {
            const sortBy = header.dataset.sort;
            if (sortState.by === sortBy) {
                sortState.dir = sortState.dir === 'asc' ? 'desc' : 'asc';
            } else {
                sortState.by = sortBy;
                sortState.dir = 'asc';
            }
            fetchUsers();
        });
    });

    createUserForm.addEventListener('submit', async function(event) {
        event.preventDefault();
        formErrors.innerHTML = '';
        const formData = new FormData(this);
        let url = API_URL;
        let method = 'POST';

        if (editState.isEditing) {
            url = `${API_URL}/${editState.userId}`;
            method = 'POST'; // HTML forms don't support PUT, so we use POST and add a _method field.
            formData.append('_method', 'PUT');
        }

        try {
            const response = await fetch(url, {
                method: method,
                body: formData,
                headers: { 'Accept': 'application/json' },
            });

            if (response.status === 422) {
                const result = await response.json();
                formErrors.innerHTML = `<ul>${Object.values(result.errors).map(errs => errs.map(e => `<li>${e}</li>`).join('')).join('')}</ul>`;
                return;
            }
            if (!response.ok) throw new Error('Form submission failed');
            
            resetFormState();
            fetchUsers();

        } catch (error) {
            console.error('Error submitting form:', error);
            formErrors.innerHTML = 'An unexpected error occurred.';
        }
    });

    userTableBody.addEventListener('click', function(event) {
        if (event.target.classList.contains('delete-btn')) {
            const userId = event.target.dataset.id;
            if (confirm(`Are you sure you want to delete user ${userId}?`)) {
                deleteUser(userId);
            }
        }
        if (event.target.classList.contains('edit-btn')) {
            const button = event.target;
            startEdit(button.dataset.id, button.dataset.name, button.dataset.city);
        }
    });

    // --- ACTIONS ---
    async function deleteUser(id) {
        try {
            const response = await fetch(`${API_URL}/${id}`, { 
                method: 'DELETE',
                headers: { 'Accept': 'application/json' },
            });
            if (!response.ok) throw new Error('Deletion failed');
            fetchUsers(); // Refresh list
        } catch (error) {
            console.error('Error deleting user:', error);
            alert('Failed to delete user.');
        }
    }

    function startEdit(id, name, city) {
        editState.isEditing = true;
        editState.userId = id;

        createUserForm.querySelector('#name').value = name;
        createUserForm.querySelector('#city').value = city;
        createUserForm.querySelector('#image').required = false; // Image is not required for update
        
        const submitButton = createUserForm.querySelector('button[type="submit"]');
        submitButton.textContent = 'Update User';
        submitButton.classList.remove('btn-primary');
        submitButton.classList.add('btn-success');
        
        window.scrollTo(0, 0); // Scroll to top to see the form
    }

    function resetFormState() {
        editState.isEditing = false;
        editState.userId = null;
        
        createUserForm.reset();
        createUserForm.querySelector('#image').required = true;
        const submitButton = createUserForm.querySelector('button[type="submit"]');
        submitButton.textContent = 'Create';
        submitButton.classList.remove('btn-success');
        submitButton.classList.add('btn-primary');
        formErrors.innerHTML = '';
    }

    // --- INITIAL LOAD ---
    fetchUsers();
});
