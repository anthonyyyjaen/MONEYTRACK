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

    case 'edit':

        $user = $_GET['user'];
        $expensecode = $_GET['expensecode'];

        $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE USERNAME = '$user' AND EXPENSECODE = '$expensecode' LIMIT 1");
        if ($res->num_rows === 0) throw new Exception("Error 002 : Expense not found.");

        $expense = $res->fetch_assoc();
        if ($expense['STATUS'] != EXPSTATUS_PENDING) throw new Exception("Error 003 : This expense is not allowed to edit.");


        $ret["status"] = 200;
        $ret["expense"] = $expense;
        break;

    case 'getExpenses':
        try {
            $tbody = "";

            $user = $_GET['user'];

            $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE USERNAME = '$user' AND STATUS = '" . EXPSTATUS_PENDING . "' AND DELDATE IS NULL ORDER BY ADDDATE DESC");
            if ($res->num_rows !== 0) {
                while ($row = $res->fetch_assoc()) {
                    $terms = generateCalendarData($user, $row);
                    $transactions = getTransactionByExpCode($conn, $user, $row['EXPENSECODE']);
                    $history = count($transactions) . " / " . count($terms);
                    $actions = tableAction($row['EXPENSECODE'], "Expense");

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
                            <td>{$actions}</td>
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
            if ($res->num_rows === 0) throw new Exception("Error 004 : Expense not found.");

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
            $query = $validatedData['QUERY'];
            unset($validatedData['QUERY']);

            if ($query == 'INSERT') {
                insertData($conn, TABLE_EXPENSE, $validatedData);
            } else if ($query == 'UPDATE' && $formData['txtseqno'] != '') {
                $where = ['SEQNO' => $formData['txtseqno']];
                updateData($conn, TABLE_EXPENSE, $validatedData, $where);
            } else throw new Exception("Error 009 : Undefined query.");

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
            if ($res->num_rows === 0) throw new Exception("Error 005 : Expense not found.");
            $expense = $res->fetch_assoc();

            $res = $conn->query("SELECT * FROM " . TABLE_TRANS . " WHERE USERNAME = '$user' AND EXPENSECODE = '$expensecode' AND TERM = $term AND DELDATE IS NULL LIMIT 1");
            if ($res->num_rows > 0) throw new Exception("Error 006 : This term is already paid.");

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

    case 'deleteExpense':
        try {
            $user = $_POST['user'];
            $expensecode = $_POST['expensecode'];

            $conn->begin_transaction();

            $where = [
                'USERNAME' => $user,
                'EXPENSECODE' => $expensecode
            ];
            deleteData($conn, TABLE_EXPENSE, $where);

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
    $user = $formData['user'];
    $code = "";
    while ($code == "") {
        $radcode = strtoupper(substr(bin2hex(random_bytes(4)), 0, 10));
        $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE EXPENSECODE = '$radcode' AND DELDATE IS NULL LIMIT 1");
        if ($res->num_rows === 0) $code = $radcode;
    }

    if (empty($formData['txtseqno'])) {
        $ispaid = isset($formData['txtispaid']) && $formData['txtispaid'] == "Y" ? true : false;
        $data = [
            'USERNAME' => $user,
            'CATEGORY' => $formData['selcategory'],
            'EXPENSECODE' => $code,
            'EXPENSENAME' => $formData['txtexpensename'],
            'PAYINTERVAL' => $formData['selpayinterval'],
            'EXPENSESTART' => empty($formData['txtstartdate']) ? null : $formData['txtstartdate'],
            'EXPENSEEND' => empty($formData['txtenddate']) ? null : $formData['txtenddate'],
            'CUSTOMDAY' => empty($formData['txtcustomday']) ? null : $formData['txtcustomday'],
            'AMOUNT' => round($formData['txtamount'], 2),
            'STATUS' => $ispaid ? EXPSTATUS_PAID : EXPSTATUS_PENDING,

            'QUERY' => 'INSERT'
        ];

        $newTransaction = buildPaidExpense($user, $data, $data['EXPENSESTART'], 1);
        insertData($conn, TABLE_TRANS, $newTransaction);

        return $data;
    } else {
        $res = $conn->query("SELECT * FROM " . TABLE_EXPENSE . " WHERE SEQNO = {$formData['txtseqno']} AND DELDATE IS NULL LIMIT 1");
        if ($res->num_rows === 0) throw new Exception("Error 001 : Expense not found.");
        $expense = $res->fetch_assoc();

        if (
            $expense['AMOUNT'] != number_format($formData['txtamount'], 2, ".", "")
            && $expense['PAYINTERVAL'] != "ONCE"
        ) {
            $transRes = $conn->query("SELECT * FROM " . TABLE_TRANS . " WHERE USERNAME = '$user' AND EXPENSECODE = '{$expense['EXPENSECODE']}' AND DELDATE IS NULL ORDER BY SEQNO DESC LIMIT 1");
            if ($transRes->num_rows == 0) throw new Exception("Error 010 : Transaction not found.");
            $transaction = $transRes->fetch_assoc();

            $data = [
                'STATUS' => EXPSTATUS_PAID,
                'EXPENSEEND' => $transaction['EXPENSEDATE']
            ];
            $where = ['SEQNO' => $expense['SEQNO']];
            updateData($conn, TABLE_EXPENSE, $data, $where);

            $newExpenseStart = date('Y-m-d', strtotime(getNextInterval($expense['PAYINTERVAL']), strtotime($transaction['EXPENSEDATE'])));

            return [
                'USERNAME' => $user,
                'CATEGORY' => $expense['CATEGORY'],
                'EXPENSECODE' => $code,
                'EXPENSENAME' => $formData['txtexpensename'],
                'PAYINTERVAL' => $expense['PAYINTERVAL'],
                'EXPENSESTART' => $newExpenseStart,
                'EXPENSEEND' => $expense['EXPENSEEND'],
                'CUSTOMDAY' => $expense['CUSTOMDAY'],
                'AMOUNT' => round($formData['txtamount'], 2),
                'STATUS' => EXPSTATUS_PENDING,

                'QUERY' => 'INSERT'
            ];
        } else {
            return [
                'EXPENSENAME' => $formData['txtexpensename'],
                'AMOUNT' => round($formData['txtamount'], 2),

                'QUERY' => 'UPDATE'
            ];
        }
    }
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
