async function initDashboard() {
  // const closeModalBtns = document.querySelectorAll(".close-modal");

  const selECCutoff = document.getElementById("seleccutoff");
  const selECMonth = document.getElementById("selecmonth");
  const selECYear = document.getElementById("selecyear");

  const selEMMonth = document.getElementById("selemmonth");
  const selEMYear = document.getElementById("selemyear");

  // closeModalBtns.forEach((btn) => {
  //   btn.addEventListener("click", () => {
  //     document.querySelectorAll(".modal").forEach((modal) => {
  //       modal.classList.remove("active");
  //     });
  //   });
  // });

  selECCutoff.addEventListener("change", (e) => {
    getExpensesByCutoff();
  });
  selECMonth.addEventListener("change", (e) => {
    getExpensesByCutoff();
  });
  selECYear.addEventListener("change", (e) => {
    getExpensesByCutoff();
  });

  selEMMonth.addEventListener("change", (e) => {
    getExpensesByMonth();
  });
  selEMYear.addEventListener("change", (e) => {
    getExpensesByMonth();
  });

  await getCutoff();
  await getExpensesByCutoff();
  await getExpensesByMonth();
  await getTransactions();
}

async function getCutoff() {
  window.showLoading();
  const user = document.getElementById("userSelect").value;

  const selECCutoff = document.getElementById("seleccutoff");
  const selECMonth = document.getElementById("selecmonth");
  const selECYear = document.getElementById("selecyear");

  const selEMMonth = document.getElementById("selemmonth");
  const selEMYear = document.getElementById("selemyear");

  $.ajax({
    url: "controllers/dashboard.php?fn=getCutoff",
    type: "GET",
    dataType: "json",
    data: {
      user: user,
    },
    success: function (data) {
      if (data.status != 200) {
        alert(data.error);
      } else {
        selECCutoff.innerHTML = data.cutoffs;
        selECMonth.innerHTML = data.months;
        selECYear.innerHTML = data.years;

        selEMMonth.innerHTML = data.months;
        selEMYear.innerHTML = data.years;
      }
    },
    error: function (xhr, status, error) {
      console.error("AJAX Error:", error);
      console.error(xhr.responseText);
    },
    complete: function () {
      window.hideLoading();
    },
  });
}

function getExpensesByCutoff() {
  window.showLoading();
  const user = document.getElementById("userSelect").value;

  const expensebycutofftablebody = document
    .getElementById("expensebycutoff-table")
    .querySelector("tbody");
  const expensebycutofftablefoot = document
    .getElementById("expensebycutoff-table")
    .querySelector("tfoot");

  var cutoff = $("#seleccutoff").val();
  var month = $("#selecmonth").val();
  var year = $("#selecyear").val();

  expensebycutofftablebody.innerHTML = "";
  expensebycutofftablefoot.innerHTML = "";

  $.ajax({
    url: "controllers/dashboard.php?fn=getExpensesByCutoff",
    type: "GET",
    dataType: "json",
    data: {
      user: user,
      cutoff: cutoff,
      month: month,
      year: year,
    },
    success: function (data) {
      if (data.status != 200) {
        alert(data.error);
      } else {
        expensebycutofftablebody.innerHTML = data.tbody;
        expensebycutofftablefoot.innerHTML = data.tfoot;
      }
    },
    error: function (xhr, status, error) {
      console.error("AJAX Error:", error);
      console.error(xhr.responseText);
    },
    complete: function () {
      window.hideLoading();
    },
  });
}

function getExpensesByMonth() {
  window.showLoading();
  const user = document.getElementById("userSelect").value;

  const expensebymonthtablebody = document
    .getElementById("expensebymonth-table")
    .querySelector("tbody");
  const expensebymonthtablefoot = document
    .getElementById("expensebymonth-table")
    .querySelector("tfoot");

  var month = $("#selemmonth").val();
  var year = $("#selemyear").val();

  expensebymonthtablebody.innerHTML = "";
  expensebymonthtablefoot.innerHTML = "";

  $.ajax({
    url: "controllers/dashboard.php?fn=getExpensesByMonth",
    type: "GET",
    dataType: "json",
    data: {
      user: user,
      month: month,
      year: year,
    },
    success: function (data) {
      if (data.status != 200) {
        alert(data.error);
      } else {
        expensebymonthtablebody.innerHTML = data.tbody;
        expensebymonthtablefoot.innerHTML = data.tfoot;
      }
    },
    error: function (xhr, status, error) {
      console.error("AJAX Error:", error);
      console.error(xhr.responseText);
    },
    complete: function () {
      window.hideLoading();
    },
  });
}

function getTransactions() {
  window.showLoading();
  const user = document.getElementById("userSelect").value;

  const transactionstablebody = document
    .getElementById("transactions-table")
    .querySelector("tbody");

  transactionstablebody.innerHTML = "";

  $.ajax({
    url: "controllers/dashboard.php?fn=getTransactions",
    type: "GET",
    dataType: "json",
    data: {
      user: user,
    },
    success: function (data) {
      if (data.status != 200) {
        alert(data.error);
      } else {
        transactionstablebody.innerHTML = data.tbody;
      }
    },
    error: function (xhr, status, error) {
      console.error("AJAX Error:", error);
      console.error(xhr.responseText);
    },
    complete: function () {
      window.hideLoading();
    },
  });
}
