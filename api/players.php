<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Players</title>
  <link rel="stylesheet" href="style.css">
</head>
<body data-api="/players">
  <main>
    <h1>Players</h1>
    <p class="sub"><a href="index.html">Home</a></p>

    <input id="search" type="search" placeholder="Search players..." aria-label="Search">
    <div id="status">Loading...</div>
    <div class="table-wrap">
      <table>
        <thead id="head"></thead>
        <tbody id="body"></tbody>
      </table>
    </div>
  </main>

  <script src="script.js"></script>
</body>
</html>
