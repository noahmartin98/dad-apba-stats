// Each page sets its own endpoint, e.g. <body data-api="/players">
const API_URL = document.body.dataset.api;

let rows = [];

async function loadData() {
  const status = document.getElementById("status");
  try {
    const res = await fetch(API_URL);
    if (!res.ok) throw new Error("Server returned " + res.status);
    rows = await res.json();
    status.textContent = rows.length + " records";
    render(rows);
  } catch (err) {
    status.textContent = "Could not load data: " + err.message;
  }
}

function render(data) {
  const head = document.getElementById("head");
  const body = document.getElementById("body");
  head.innerHTML = "";
  body.innerHTML = "";
  if (!data.length) return;

  const keys = Object.keys(data[0]);
  const headRow = document.createElement("tr");
  keys.forEach(k => {
    const th = document.createElement("th");
    th.textContent = k;
    headRow.appendChild(th);
  });
  head.appendChild(headRow);

  data.forEach(row => {
    const tr = document.createElement("tr");
    keys.forEach(k => {
      const td = document.createElement("td");
      td.textContent = row[k] ?? "";
      tr.appendChild(td);
    });
    body.appendChild(tr);
  });
}

document.getElementById("search").addEventListener("input", e => {
  const q = e.target.value.toLowerCase();
  const filtered = rows.filter(r =>
    Object.values(r).some(v => String(v).toLowerCase().includes(q))
  );
  document.getElementById("status").textContent = filtered.length + " records";
  render(filtered);
});

loadData();
