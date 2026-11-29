<?php

require "G_Controller.php";
require "../config/database.php";

$ret = [];
$ret["status"] = null;
$ret["error"] = "";
$ret["response"] = [];

$function = $_GET['fn'] ?? '';

switch ($function) {
    case 'getCategory':
        $res = $conn->query("SHOW COLUMNS FROM " . TABLE_EXPENSE . " LIKE 'CATEGORY'");
        $type = $res->fetch_assoc()['Type'];

        $ret["status"] = 200;
        $ret["response"] = buildEnumElments("Category", $type);
        break;

    case 'getInterval':
        $res = $conn->query("SHOW COLUMNS FROM " . TABLE_EXPENSE . " LIKE 'PAYINTERVAL'");
        $type = $res->fetch_assoc()['Type'];

        $ret["status"] = 200;
        $ret["response"] = buildEnumElments("Pay Interval", $type);
        break;

    case 'getExpenses':
        try {
            $tbody .= "";

            $user = $_GET['user'];

            $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE USERNAME = '$user' AND STATUS = '" . EXPSTATUS_PENDING . "' AND DELDATE IS NULL ORDER BY ADDDATE DESC");
            if ($res->num_rows !== 0) {
                while ($row = $res->fetch_assoc()) {
                    $terms = generateCalendarData($user, $row);
                    $transactions = getTransactionByExpCode($conn, $user, $row['EXPENSECODE']);
                    $history = count($transactions) . " / " . count($terms);

                    $tbody .= "
                        <tr>
                            <td>{$row['CATEGORY']}</td>
                            <td>{$row['EXPENSECODE']}</td>
                            <td>{$row['EXPENSENAME']}</td>
                            <td>{$row['PAYINTERVAL']}</td>
                            <td>{$row['EXPENSESTART']}</td>
                            <td>{$row['EXPENSEEND']}</td>
                            <td>{$row['AMOUNT']}</td>
                            <td>{$row['STATUS']}</td>
                            <td>{$history}</td>
                        </tr>
                    ";
                }
            } else {
                $tbody .= "<tr><td colspan=4>No Expense</td></tr>";
            }

            $ret["status"] = 200;
            $ret['tbody'] = $tbody;
        } catch (Exception $e) {
            $ret['status'] = 400;
            $ret['error'] = $e->getMessage();
        }
        break;

    case 'getExpensesForCalendar':
        try {
            $user = $_GET['user'];
            $caledarDetails = [];

            $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE USERNAME = '$user' AND STATUS = '" . EXPSTATUS_PENDING . "' AND DELDATE IS NULL");
            if ($res->num_rows !== 0) {
                $colorIndex = 0;
                while ($row = $res->fetch_assoc()) {
                    $transactions = getTransactionByExpCode($conn, $user, $row['EXPENSECODE']);
                    $caledarDetails = array_merge(
                        $caledarDetails,
                        array_values(generateCalendarData($user, $row, "", [], calendarColor($colorIndex), $transactions))
                    );
                    $colorIndex++;
                }
            }

            $ret["status"] = 200;
            $ret['response'] = $caledarDetails;
        } catch (Exception $e) {
            $ret['status'] = 400;
            $ret['error'] = $e->getMessage();
        }
        break;

    case 'getExpense':
        try {
            $user = $_GET['user'];
            $expensecode = $_GET['expensecode'];

            $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE USERNAME = '$user' AND EXPENSECODE = '$expensecode' AND STATUS = '" . EXPSTATUS_PENDING . "' AND DELDATE IS NULL LIMIT 1");
            if ($res->num_rows === 0) throw new Exception("Expense not found");

            $status = "<span class='status-badge pending'> PENDING </span>";

            $detail = $res->fetch_assoc();
            $calDetail = generateCalendarData($user, $detail);
            $transactions = getTransactionByExpCode($conn, $user, $detail['EXPENSECODE']);

            $totalpaid = 0;
            $totalamount = 0;
            $timeline = "";
            foreach ($calDetail as $key => $calData) {
                $totalamount += floatval($detail['AMOUNT']);

                $term = $key + 1;
                $isPaid = empty($transactions[$calData['date']]) ? false : true;
                $totalpaid += empty($transactions[$calData['date']]) ? 0 : floatval($transactions[$calData['date']]['PAIDAMT']);

                $timeline .= "
                    <div class='timeline-item'>
                        <div class='marker'></div>
                        <div class='content'>
                            <h3>{$calData['name']}</h3>
                            <time datetime='{$calData['date']}'>" . dateFormat($calData['date']) . "</time>
                            <p>" . numberFormat($detail['AMOUNT']) . "</p>
                        </div>
                        <button
                            type='button'
                            class='paid-button btn " . ($isPaid ? 'btn-paid' : 'btn-mark-paid') . "'
                            " . ($isPaid ? 'disabled' : '') . "
                            data-id='{$detail['EXPENSECODE']}|$term|{$calData['date']}'>

                            <i class='bi " . ($isPaid ? 'bi-check-circle-fill' : 'bi-credit-card') . "'></i>
                            " . ($isPaid ? 'Paid' : 'Mark as Paid') . "
                        </button>
                    </div>
                ";
            }
            $detail['TOTALPAID'] = numberFormat($totalpaid);
            $detail['TOTALAMOUNT'] = numberFormat($totalamount);
            $detail['BALANCE'] = numberFormat($totalamount - $totalpaid);

            $ret["status"] = 200;
            $ret['response']['detail'] = $detail;
            $ret['response']['status'] = $status;
            $ret['response']['timeline'] = $timeline;
        } catch (Exception $e) {
            $ret['status'] = 400;
            $ret['error'] = $e->getMessage();
        }
        break;

    case 'saveExpenses':
        try {
            $formData = json_decode(file_get_contents("php://input"), true);

            $conn->begin_transaction();

            $validatedData = buildExpense($conn, $formData);
            insertData($conn, TABLE_EXPENSE, $validatedData);

            $conn->commit();
            $ret["status"] = 200;
        } catch (Exception $e) {
            $conn->rollback();
            $ret['status'] = 400;
            $ret['error'] = $e->getMessage();
        }
        break;

    case 'paidExpense':
        try {
            $user = $_POST['user'];
            $expensecode = $_POST['expensecode'];
            $term = $_POST['term'];
            $paiddate = $_POST['paiddate'];
            $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE USERNAME = '$user' AND EXPENSECODE = '$expensecode' AND STATUS = '" . EXPSTATUS_PENDING . "' AND DELDATE IS NULL LIMIT 1");
            if ($res->num_rows === 0) throw new Exception("Expense not found.");
            $expense = $res->fetch_assoc();

            $res = $conn->query("SELECT * FROM " . TABLE_TRANS . " WHERE USERNAME = '$user' AND EXPENSECODE = '$expensecode' AND TERM = $term AND DELDATE IS NULL LIMIT 1");
            if ($res->num_rows > 0) throw new Exception("This term is already paid.");

            $conn->begin_transaction();

            $terms = generateCalendarData($user, $expense);
            $transactions = getTransactionByExpCode($conn, $user, $expense['EXPENSECODE']);

            $formattedTransactionData = buildPaidExpense($user, $expense, $paiddate, $term);
            insertData($conn, TABLE_TRANS, $formattedTransactionData);

            if (count($terms) == (count($transactions) + 1)) {
                $statusData = ['STATUS' => EXPSTATUS_PAID];
                $where = [
                    'EXPENSECODE' => $expensecode,
                    'STATUS' => EXPSTATUS_PENDING,
                    'DELDATE' => null
                ];
                updateData($conn, TABLE_EXPENSE, $statusData, $where);
            }

            $conn->commit();
            $ret["status"] = 200;
        } catch (Exception $e) {
            $conn->rollback();
            $ret['status'] = 400;
            $ret['error'] = $e->getMessage();
        }
        break;

    default:
        $ret['status'] = 404;
        $ret['error'] = 'Undefined Function.';
        break;
}

echo json_encode($ret);

function buildExpense($conn, $formData)
{
    $code = "";

    while ($code == "") {
        $radcode = strtoupper(substr(bin2hex(random_bytes(4)), 0, 10));
        $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE EXPENSECODE = '$radcode' AND DELDATE IS NULL LIMIT 1");
        if ($res->num_rows === 0) $code = $radcode;
    }

    return [
        'USERNAME' => $formData['user'],
        'CATEGORY' => $formData['selcategory'],
        'EXPENSECODE' => $code,
        'EXPENSENAME' => $formData['txtexpensename'],
        'PAYINTERVAL' => $formData['selpayinterval'],
        'EXPENSESTART' => empty($formData['txtstartdate']) ? null : $formData['txtstartdate'],
        'EXPENSEEND' => empty($formData['txtenddate']) ? null : $formData['txtenddate'],
        'CUSTOMDAY' => empty($formData['txtcustomday']) ? null : $formData['txtcustomday'],
        'AMOUNT' => round($formData['txtamount'], 2),
        'STATUS' => 'Pending'
    ];
}

function buildPaidExpense(
    string $user,
    array $expense,
    string $paiddate,
    string $term,
) {

    $transno = "T" . date("YmdHis") . str_pad($term, 3, '0', STR_PAD_LEFT) . $expense['EXPENSECODE'];
    return [
        'USERNAME' => $user,
        'TRANSNO' => $transno,
        'EXPENSECODE' => $expense['EXPENSECODE'],
        'EXPENSEDATE' => $paiddate,
        'TERM' => $term,
        'PAIDAMT' => $expense['AMOUNT'],
        'PAIDDATE' => date("Y-m-d H:i:s"),
    ];
}
