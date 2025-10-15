<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h1>Users</h1>

        <div class="card mb-4">
            <div class="card-header">
                Create User
            </div>
            <div class="card-body">
                <form id="createUserForm" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="city" class="form-label">City</label>
                        <input type="text" class="form-control" id="city" name="city" required>
                    </div>
                    <div class="mb-3">
                        <label for="image" class="form-label">Image (JPG, PNG)</label>
                        <input type="file" class="form-control" id="image" name="image" accept="image/jpeg,image/png" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Create</button>
                </form>
                <div id="form-errors" class="mt-3 text-danger"></div>
            </div>
        </div>

        <h2>User List</h2>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th scope="col" data-sort="name" style="cursor: pointer;">Name</th>
                    <th scope="col" data-sort="city" style="cursor: pointer;">City</th>
                    <th scope="col" data-sort="images_count" style="cursor: pointer;">Images Count</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody id="user-table-body">
                <!-- Users will be loaded here -->
            </tbody>
        </table>
        <nav id="pagination-links"></nav>
    </div>

    <script src="{{ asset('js/users.js') }}" defer></script>
</body>
</html>
