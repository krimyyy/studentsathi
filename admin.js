// admin.js

// ============================
// COMMON UTILITIES
// ============================

function logout() {
  alert("Logging out...");
  window.location.href = "admin_login.html";
}

function toggleAdminPassword() {
  const input = document.getElementById("adminPassword");
  input.type = input.type === "password" ? "text" : "password";
}

function previewAdminImage(event) {
  const reader = new FileReader();
  reader.onload = function () {
    document.getElementById("adminPreview").src = reader.result;
  };
  reader.readAsDataURL(event.target.files[0]);
}

function saveAdminSettings(event) {
  event.preventDefault();
  alert("Settings saved!");
}

function resetAdminSettings() {
  document.getElementById("adminName").value = "";
  document.getElementById("adminPassword").value = "";
  document.getElementById("adminPreview").src = "admin_default.png";
}

function filterTable(tableId, query) {
  const table = document.getElementById(tableId).getElementsByTagName("tbody")[0];
  const rows = table.getElementsByTagName("tr");
  query = query.toLowerCase();

  for (let row of rows) {
    let match = false;
    for (let cell of row.cells) {
      if (cell.textContent.toLowerCase().includes(query)) {
        match = true;
        break;
      }
    }
    row.style.display = match ? "" : "none";
  }
}

function exportCSV(dataArray, filename) {
  if (!dataArray || dataArray.length === 0) {
    alert("No data available.");
    return;
  }

  const headers = Object.keys(dataArray[0]);
  const csv = [
    headers.join(","), 
    ...dataArray.map(row => headers.map(h => JSON.stringify(row[h] || "")).join(","))
  ].join("\n");

  const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
  const link = document.createElement("a");
  link.href = URL.createObjectURL(blob);
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
}

// ============================
// STUDENT MODULE
// ============================

const students = JSON.parse(localStorage.getItem("students")) || [];

function submitStudent(event) {
  event.preventDefault();
  const name = document.getElementById("studentName").value;
  const email = document.getElementById("studentEmail").value;
  const course = document.getElementById("studentCourse").value;

  // ✅ Get next sequential ID (1, 2, 3...)
  const maxId = students.length > 0 ? Math.max(...students.map(s => s.id || 0)) : 0;
  const newStudent = {
    id: maxId + 1,
    name,
    email,
    course
  };

  students.push(newStudent);
  localStorage.setItem("students", JSON.stringify(students));
  appendStudentRow(newStudent);

  document.getElementById("studentModal").querySelector("form").reset();
  bootstrap.Modal.getInstance(document.getElementById("studentModal")).hide();
}

function appendStudentRow(student) {
  const row = document.createElement("tr");
  row.innerHTML = `
    <td>${student.id}</td>
    <td>${student.name}</td>
    <td>${student.email}</td>
    <td>${student.course}</td>
    <td>
      <button class="btn btn-sm btn-warning me-1" onclick="editStudent(${student.id})" title="Edit">
        <i class="bi bi-pencil-fill"></i>
      </button>
      <button class="btn btn-sm btn-danger" onclick="deleteStudent(${student.id})" title="Delete">
        <i class="bi bi-trash-fill"></i>
      </button>
    </td>
  `;
  document.getElementById("studentTable").appendChild(row);
}


function viewStudent(id) {
  const student = students.find(s => s.id === id);
  if (student) {
    alert(`📄 Student Info:\n\nID: ${student.id}\nName: ${student.name}\nEmail: ${student.email}\nCourse: ${student.course}`);
  } else {
    alert("Student not found.");
  }
}

function editStudent(id) {
  const student = students.find(s => s.id === id);
  if (!student) return alert("Student not found!");

  // Fill form fields
  document.getElementById("studentName").value = student.name;
  document.getElementById("studentEmail").value = student.email;
  document.getElementById("studentCourse").value = student.course;

  document.getElementById("studentModalLabel").innerText = "Update Student";
  document.querySelector("#studentModal button[type='submit']").innerText = "Update Student";

  const form = document.querySelector("#studentModal form");
  form.onsubmit = function (event) {
    event.preventDefault();

    student.name = document.getElementById("studentName").value;
    student.email = document.getElementById("studentEmail").value;
    student.course = document.getElementById("studentCourse").value;

    localStorage.setItem("students", JSON.stringify(students));
    bootstrap.Modal.getInstance(document.getElementById("studentModal")).hide();
    loadStudents();

    document.getElementById("studentModalLabel").innerText = "Add Student";
    document.querySelector("#studentModal button[type='submit']").innerText = "Add Student";

    form.onsubmit = submitStudent;
    form.reset();
  };

  new bootstrap.Modal(document.getElementById("studentModal")).show();
}



function loadStudents() {
  if (document.getElementById("studentTable")) {
    document.getElementById("studentTable").innerHTML = "";
    students.forEach(appendStudentRow);
  }
}

function deleteStudent(id) {
  const index = students.findIndex(s => s.id === id);
  if (index !== -1) {
    students.splice(index, 1);
    localStorage.setItem("students", JSON.stringify(students));
    loadStudents();
  }
}

// ============================
// FACULTY MODULE
// ============================

const faculty = JSON.parse(localStorage.getItem("faculty")) || [];

function submitFaculty(event) {
  event.preventDefault();

  const name = document.getElementById("facultyName").value;
  const email = document.getElementById("facultyEmail").value;
  const dept = document.getElementById("facultyDept").value;

  // ✅ Use auto-increment ID like 1, 2, 3, ...
  const maxId = faculty.length > 0 ? Math.max(...faculty.map(f => f.id || 0)) : 0;
  const newFaculty = {
    id: maxId + 1,
    name,
    email,
    dept
  };

  faculty.push(newFaculty);
  localStorage.setItem("faculty", JSON.stringify(faculty));
  appendFacultyRow(newFaculty);

  document.getElementById("facultyModal").querySelector("form").reset();
  bootstrap.Modal.getInstance(document.getElementById("facultyModal")).hide();
}

function appendFacultyRow(facultyMember) {
  const row = document.createElement("tr");
  row.innerHTML = `
    <td>${facultyMember.id}</td>
    <td>${facultyMember.name}</td>
    <td>${facultyMember.email}</td>
    <td>${facultyMember.dept}</td>
    <td>
      <button class="btn btn-sm btn-warning me-1" onclick="editFaculty(${facultyMember.id})" title="Edit">
        <i class="bi bi-pencil-fill"></i>
      </button>
      <button class="btn btn-sm btn-danger" onclick="deleteFaculty(${facultyMember.id})" title="Delete">
        <i class="bi bi-trash-fill"></i>
      </button>
    </td>
  `;
  document.getElementById("facultyTable").appendChild(row);
}

function loadFaculty() {
  if (document.getElementById("facultyTable")) {
    document.getElementById("facultyTable").innerHTML = "";
    faculty.forEach(appendFacultyRow);
  }
}

function editFaculty(id) {
  const fac = faculty.find(f => f.id === id);
  if (!fac) return alert("Faculty not found");

  document.getElementById("facultyName").value = fac.name;
  document.getElementById("facultyEmail").value = fac.email;
  document.getElementById("facultyDept").value = fac.dept;

  // ✅ Change modal title & button text for edit
  document.getElementById("facultyModalLabel").innerText = "Update Faculty";
  document.querySelector("#facultyModal button[type='submit']").innerText = "Update Faculty";

  const form = document.querySelector("#facultyModal form");
  form.onsubmit = function (event) {
    event.preventDefault();
    fac.name = document.getElementById("facultyName").value;
    fac.email = document.getElementById("facultyEmail").value;
    fac.dept = document.getElementById("facultyDept").value;

    localStorage.setItem("faculty", JSON.stringify(faculty));
    bootstrap.Modal.getInstance(document.getElementById("facultyModal")).hide();
    loadFaculty();

    // ✅ Reset modal back to add mode
    document.getElementById("facultyModalLabel").innerText = "Add Faculty";
    document.querySelector("#facultyModal button[type='submit']").innerText = "Add Faculty";
    form.onsubmit = submitFaculty;
    form.reset();
  };

  new bootstrap.Modal(document.getElementById("facultyModal")).show();
}

function deleteFaculty(id) {
  const index = faculty.findIndex(f => f.id === id);
  if (index !== -1) {
    faculty.splice(index, 1);
    localStorage.setItem("faculty", JSON.stringify(faculty));
    loadFaculty();
  }
}

// ============================
// INSTITUTE MODULE
// ============================

const institutes = JSON.parse(localStorage.getItem("institutes")) || [];

function submitInstitute(event) {
  event.preventDefault();
  const name = document.getElementById("instName").value;
  const code = document.getElementById("instCode").value;
  const email = document.getElementById("instEmail").value;
  const address = document.getElementById("instAddress").value;

  const newInst = { id: Date.now(), name, code, email, address };
  institutes.push(newInst);
  localStorage.setItem("institutes", JSON.stringify(institutes));
  appendInstituteRow(newInst);

  document.getElementById("instituteModal").querySelector("form").reset();
  bootstrap.Modal.getInstance(document.getElementById("instituteModal")).hide();
}

function appendInstituteRow(inst) {
  const row = document.createElement("tr");
  row.innerHTML = `
    <td>${inst.name}</td>
    <td>${inst.code}</td>
    <td>${inst.email}</td>
    <td>${inst.address}</td>
    <td>
      <button class="btn btn-sm btn-warning me-1" onclick="editInstitute(${inst.id})" title="Edit">
        <i class="bi bi-pencil-fill"></i>
      </button>
      <button class="btn btn-sm btn-danger" onclick="deleteInstitute(${inst.id})" title="Delete">
        <i class="bi bi-trash-fill"></i>
      </button>
    </td>
  `;
  document.getElementById("instituteTable").appendChild(row);
}

function editInstitute(id) {
  const inst = institutes.find(i => i.id === id);
  if (!inst) return alert("Institute not found");

  document.getElementById("instName").value = inst.name;
  document.getElementById("instCode").value = inst.code;
  document.getElementById("instEmail").value = inst.email;
  document.getElementById("instAddress").value = inst.address;

  document.getElementById("instituteModalLabel").innerText = "Update Institute";
  document.querySelector("#instituteModal button[type='submit']").innerText = "Update Institute";

  const form = document.querySelector("#instituteModal form");
  form.onsubmit = function (event) {
    event.preventDefault();

    inst.name = document.getElementById("instName").value;
    inst.code = document.getElementById("instCode").value;
    inst.email = document.getElementById("instEmail").value;
    inst.address = document.getElementById("instAddress").value;

    localStorage.setItem("institutes", JSON.stringify(institutes));
    bootstrap.Modal.getInstance(document.getElementById("instituteModal")).hide();
    loadInstitutes();

    // Reset to add mode
    document.getElementById("instituteModalLabel").innerText = "Add Institute";
    document.querySelector("#instituteModal button[type='submit']").innerText = "Add Institute";
    form.onsubmit = submitInstitute;
    form.reset();
  };

  new bootstrap.Modal(document.getElementById("instituteModal")).show();
}

function loadInstitutes() {
  if (document.getElementById("instituteTable")) {
    document.getElementById("instituteTable").innerHTML = "";
    institutes.forEach(appendInstituteRow);
  }
}

function deleteInstitute(id) {
  const index = institutes.findIndex(i => i.id === id);
  if (index !== -1) {
    institutes.splice(index, 1);
    localStorage.setItem("institutes", JSON.stringify(institutes));
    loadInstitutes();
  }
}

// ============================
// INIT ALL MODULES ON LOAD
// ============================

document.addEventListener("DOMContentLoaded", () => {
  loadStudents();
  loadFaculty();
  loadInstitutes();
});
