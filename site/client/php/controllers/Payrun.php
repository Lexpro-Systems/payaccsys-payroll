<?php

//Make sure that this file was not accessed directly
System::denyDirectAccess();

// Includes
System::includeFile('Util.php');
System::includeFile('PayslipUtil.php');
System::includeFile('LeaveUtil.php');
System::includeFile('payrun_import/PayrunImportData.php');
System::includeFile('payrun_import/PayrunImportValidator.php');
System::includeFile('payrun_import/AssignPayrunImportData.php');
System::includeFile('payrun_import/TransformPayrunImportData.php');

// Use the spout module
use Box\Spout\Writer\Common\Creator\WriterEntityFactory;
use Box\Spout\Common\Type;

System::useModule('spout');


//
// PAYRUN CONTROLLER CLASS
//

class Payrun extends Controller
{

    //
    // PROTECTED MEMBER VARIABLES
    //

    protected $csrfWhitelist = [];
    protected $authenticationWhitelist = [];


    //
    // PUBLIC FUNCTIONS
    //

    // Function to edit description of selected payrun
    //
    // Required Parameters
    //  payrunId            The id of the payrun whose description to get
    //
    //
    // Optional Parameters
    //  None
    //  
    public function getDescription($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]

            // Optional parameters

        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];

        // Load the payrun from the payruns table
        $sqlQuery = 'SELECT description FROM payruns WHERE id = $1';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Check if the payrun was found
        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $data['payrunId'] . '\' not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payrunDescription = $sqlRow['description'];

        // Send result
        echo (json_encode([
            'ok' => true,
            'payrunDescription' => $payrunDescription
        ]));

        return true;
    }


    // Function to edit description of selected payrun
    //
    // Required Parameters
    //  payrunId            The id of the payrun whose description to edit
    //  payrunDescription   The description of the payrun to edit
    //
    // Optional Parameters
    //  None
    //  
    public function editDescription($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
            'payrunDescription' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => true]

            // Optional parameters

        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];
        $payrunDescription = $data['payrunDescription'];
        // Load the payrun from the payruns table
        $sqlQuery =
            'UPDATE payruns SET ' .
            'description = $1 ' .
            'WHERE ' .
            'payruns.id = $2;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunDescription, $payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Send result
        echo (json_encode([
            'ok' => true,
            'payrunDescription' => $payrunDescription
        ]));

        return true;
    }

    // Function to gets the last payrun to_date to use as the default current payrun from date
    // and checks to see if dates overlap with any other payruns
    // 
    //
    // Required Parameters
    //  None
    //
    // Optional Parameters
    //  None
    public function getDefaultDates($data, $user, $db)
    {
        // Query to get available to_date
        // $sqlQuery = 'SELECT to_date FROM payruns WHERE to_date < NOW() ORDER BY to_date DESC LIMIT 1';
        $sqlQuery = 'SELECT from_date, to_date FROM payruns ORDER BY to_date DESC LIMIT 1';

        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Set the default dates to the first and last day of the current month
        $currentFromDate = date('Y-m-01'); // hard-coded '01' for first day
        $currentToDate = new DateTime($currentFromDate);
        $currentToDate = $currentToDate->format('Y-m-t'); // 2025-05-28 Ray King: Y-m-t is the last day of current month

        // Was a result returned
        if ($sqlResult->getRowCount() == 1) {
            $sqlRow = $sqlResult->fetchAssociative();

            // Was a date found?
            if ($sqlRow['to_date'] !== null) {
                // Get the number of months between the from and to dates
                $datetime1 = date_create($sqlRow['from_date']);
                $datetime2 = date_create($sqlRow['to_date']);
                $interval = date_diff($datetime1, $datetime2);
                $monthDiff = $interval->format('%m');

                // Set the from date to one day after the last to date
                $currentFromDate = $sqlRow['to_date'];
                // $currentFromDate = str_replace('-', '/', $currentFromDate);
                $currentFromDate = date('Y-m-d', strtotime($currentFromDate . "+1 days"));

                // $currentToDate = date(substr($currentFromDate, 0, 4). '-' . substr($currentFromDate, 5, 2) . '-t');
                $currentToDate = new DateTime($currentFromDate);
                $currentToDate->modify('+' . $monthDiff . ' months');
                $currentToDate = $currentToDate->format('Y-m-t');
            }
        }

        // // Query to check if dates overlaps with any payruns
        // $sqlQuery = 'SELECT id FROM payruns WHERE (from_date <= $1 AND to_date >= $1) OR (to_date > $2 AND from_date <= $2) ORDER BY to_date ASC';
        // $sqlResult = $db->paramQuery($sqlQuery, [$currentFromDate, $currentToDate]);
        // if( $sqlResult->getRowCount() > 0 ) {
        //     $currentFromDate = null;
        //     $currentToDate = null;
        // }

        echo (json_encode([
            'ok' => true,
            'fromDate' => $currentFromDate,
            'toDate' => $currentToDate
        ]));
        return true;
    }

    // Function to generate a payrun for a given period
    //
    // Required Parameters
    //  departmentId        The department for which the payrun should be generated
    //  startDate           Start date of the payrun.
    //  endDate             End date of the payrun.
    //  description         A description of the payrun.
    //
    // Optional Parameters
    //  None
    public function generate($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            'departmentId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true],
            'startDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
            'endDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
            'description' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $departmentId = $data['departmentId'];
        $startDate = new DateTime($data['startDate']);
        $endDate = new DateTime($data['endDate']);

        // Check that the start date is before the end date
        if ($endDate < $startDate) {
            echo (json_encode(['ok' => false, 'error' => 'The payrun\'s end date can\'t be before it\'s start date.']));
            return false;
        }

        // Get the user data
        $userData = System::getUserData();

        // Get the PAYE Calculation method for the company
        $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
        $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        // // Check that we do not have any overlapping payruns
        // $sqlQuery =
        //     'SELECT ' .
        //         'id ' .
        //     'FROM ' .
        //         'payruns ' .
        //     'WHERE ' .
        //         '($1 >= from_date AND $1 <= to_date) OR ' .
        //         '($2 >= from_date AND $2 <= to_date)';
        // $sqlResult = $db->paramQuery($sqlQuery, [$data['startDate'], $data['endDate']]);
        // if( !$sqlResult->isValid() ) {
        //     echo( json_encode(['ok' => false, 'error' => 'Database error.']) );
        //     return false;
        // }

        // // If the result has any rows then this payrun overlaps with an existing one.
        // if( $sqlResult->getRowCount() > 0 ) {
        //     echo( json_encode(['ok' => false, 'error' => 'There is another payrun that overlaps with the provided period.']) );
        //     return false;
        // }

        // Start transaction
        $db->startTransaction();

        // Lock the relevant tables
        $db->paramQuery('LOCK TABLE loan_payments IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payruns IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payslip_items IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payslips IN ACCESS EXCLUSIVE MODE', []);

        // Add the payrun to the database
        $sqlQuery =
            'INSERT INTO ' .
            'payruns ( ' .
            'description, ' .
            'from_date, ' .
            'to_date, ' .
            'department_id, ' .
            'created_on, ' .
            'processed_on, ' .
            'created_by_user_id ' .
            ') ' .
            'VALUES ( ' .
            '$1, $2, $3, $4, $5, $6, $7 ' .
            ') ' .
            'RETURNING id;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $data['description'],   // description
            $data['startDate'],     // from_date
            $data['endDate'],       // to_date
            $data['departmentId'],  // department_id
            date('Y-m-d', time()),  // created_on
            null,                   // processed_on
            $userData['id']         // created_by_user_id
        ]);

        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payrunId = $sqlRow['id'];
        $startDate = new DateTime($data['startDate']);
        $endDate = new DateTime($data['endDate']);

        // Get the payslips for the payrun
        $result = $this->generatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $startDate, $endDate, $departmentId, $payrunId);
        if ($result['ok'] !== true) {
            echo (json_encode(['ok' => false, 'error' => $result['error']]));
            return false;
        }

        // Add the payslips (and their items) to the database
        $payslips = $result['payslips'];
        for ($j = 0; $j < count($payslips); $j++) {
            // Add the payslip to the database
            $sqlQuery =
                'INSERT INTO ' .
                'payslips ( ' .
                'payrun_id, ' .
                'employee_id, ' .
                'period, ' .
                'sars_year, ' .
                'from_date, ' .
                'to_date, ' .
                'status_code, ' .
                'payment_period_code, ' .
                'payment_period_end_day, ' .
                'paye_calculation_type_code, ' .
                'paye_bonus_calculation_type_code ' .
                ') ' .
                'VALUES ( ' .
                '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11 ' .
                ') ' .
                'RETURNING id;';
            $sqlResult = $db->paramQuery($sqlQuery, [
                $payrunId,                              // payrun_id
                $payslips[$j]['employee']['id'],        // employee_id
                $payslips[$j]['taxPeriod']['number'],   // period
                $payslips[$j]['taxPeriod']['taxYear'],  // sars_year
                $payslips[$j]['fromDate'],              // from_date
                $payslips[$j]['toDate'],                // to_date
                'ACTI',                                 // status_code
                $payslips[$j]['taxPeriod']['type'],     // payment_period_code
                $payslips[$j]['employee']['paymentPeriodEndDay'], // payment_period_end_day
                $payeCalculationTypeCode,               // paye_calculation_type_code
                $payeBonusCalculationTypeCode           // paye_bonus_calculation_type_code
            ]);

            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            $sqlRow = $sqlResult->fetchAssociative();
            $payslipId = $sqlRow['id'];

            // Add the payslip items to the database
            for ($k = 0; $k < count($payslips[$j]['items']); $k++) {
                // Set the accrual date, if any
                $accrualDate = null;
                if (isset($payslips[$j]['items'][$k]['accrualDate'])) {
                    $accrualDate = $payslips[$j]['items'][$k]['accrualDate'];
                }

                // Calculate the payslip item total
                $total = null;
                if ($payslips[$j]['items'][$k]['rate'] !== null) {
                    if ($payslips[$j]['items'][$k]['units'] !== null) {
                        $total = $payslips[$j]['items'][$k]['rate'] *
                            $payslips[$j]['items'][$k]['units'];
                    }
                } else if ($payslips[$j]['items'][$k]['amount'] !== null) {
                    $total = $payslips[$j]['items'][$k]['amount'];
                }

                //2025-05-15 Added to eliminate comma error
                // $total = (float)$total;

                $sqlQuery =
                    'INSERT INTO ' .
                    'payslip_items ( ' .
                    'payslip_id, ' .
                    'payslip_item_type_code, ' .
                    'description, ' .
                    'accrual_date, ' .
                    'auto_calculate, ' .
                    'units, ' .
                    'rate, ' .
                    'total, ' .
                    'provident_fund_id, ' .
                    'include_in_nett_pay ' .
                    ') ' .
                    'VALUES ( ' .
                    '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10 ' .
                    ') ' .
                    'RETURNING id;';
                $sqlResult = $db->paramQuery($sqlQuery, [
                    $payslipId,                                         // payslip_id
                    $payslips[$j]['items'][$k]['type']['code'],         // payslip_item_type_code
                    $payslips[$j]['items'][$k]['description'],          // description
                    $accrualDate,                                       // accrual_date
                    $payslips[$j]['items'][$k]['autoCalculate'],        // auto_calculate
                    $payslips[$j]['items'][$k]['units'],                // units
                    $payslips[$j]['items'][$k]['rate'],                 // rate
                    $total,                                             // total
                    $payslips[$j]['items'][$k]['providentFund']['id'],  // provident_fund_id
                    $payslips[$j]['items'][$k]['includeInNettPay']      // include_in_nett_pay
                ]);
                if (!$sqlResult->isValid()) {
                    echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                    return false;
                }
                $sqlRow = $sqlResult->fetchAssociative();
                $payslipItemId = $sqlRow['id'];

                // Add loan payments, if any
                if (($payslips[$j]['items'][$k]['type']['code'] === '2008') && ($payslips[$j]['items'][$k]['loan']['id'] !== null)) {
                    // Add the loan payment to the table
                    $sqlQuery =
                        'INSERT INTO ' .
                        'loan_payments ( ' .
                        'loan_id, ' .
                        'interest_rate, ' .
                        'interest_amount, ' .
                        'paid_amount, ' .
                        'paid_on, ' .
                        'payslip_item_id, ' .
                        'added_by_user_id ' .
                        ') ' .
                        'VALUES ( ' .
                        '$1, $2, $3, $4, $5, $6, $7 ' .
                        ');';
                    $sqlResult = $db->paramQuery($sqlQuery, [
                        $payslips[$j]['items'][$k]['loan']['id'],               // loan_id
                        $payslips[$j]['items'][$k]['loan']['interestRate'],     // interest_rate
                        $payslips[$j]['items'][$k]['loan']['interestAmount'],   // interest_amount
                        $total,                                                 // paid_amount
                        $payslips[$j]['toDate'],                                // paid_on
                        $payslipItemId,                                         // payslip_item_id
                        null                                                    // added_by_user_id
                    ]);
                    if (!$sqlResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }
                }
            }
        }

        // Commit the sql transaction
        $db->commitTransaction();

        // Send result
        echo (json_encode([
            'ok' => true,
            'startDate' => $startDate->format('Y-m-d H:i:s'),
            'endDate' => $endDate->format('Y-m-d H:i:s')
        ]));

        return true;
    }

    // Function to refresh the specified payrun by generating all missing payslips, if any
    //
    // Required Parameters
    //  payrunId        The id of the payrun whose details to get
    //
    // Optional Parameters
    //  None
    function refresh($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];

        // Load the payrun from the payruns table
        $sqlQuery =
            'SELECT ' .
            'payruns.description, ' .
            'payruns.from_date, ' .
            'payruns.to_date, ' .
            'payruns.department_id, ' .
            'payruns.created_on, ' .
            'payruns.processed_on ' .
            'FROM ' .
            'payruns ' .
            'WHERE ' .
            'payruns.id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Check if the payrun was found
        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' not found.']));
            return false;
        }

        // Remember the payrun details
        $sqlRow = $sqlResult->fetchAssociative();
        $departmentId = $sqlRow['department_id'];
        $startDate = new DateTime($sqlRow['from_date']);
        $endDate = new DateTime($sqlRow['to_date']);

        // Was the payrun processed?
        if ($sqlRow['processed_on'] != null) {
            // echo( json_encode( ['ok' => false, 'error' => 'The specified payrun cannot be altered because it has already been processed.'] ) );
            echo (json_encode(['ok' => true]));
            return false;
        }

        // Get the PAYE Calculation method for the company
        $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
        $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        // Get the payslips for the payrun
        $result = $this->generatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $startDate, $endDate, $departmentId, $payrunId);
        if ($result['ok'] !== true) {
            echo (json_encode(['ok' => false, 'error' => $result['error']]));
            return false;
        }
        $generatedPayslips = $result['payslips'];

        // Get the current payslips for the payrun
        $sqlQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.period, ' .
            'payslips.sars_year, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.status_code, ' .
            'payslips.payment_period_code, ' .
            'payslips.payment_period_end_day, ' .
            'payslips.employee_id ' .
            'FROM ' .
            'payslips ' .
            'WHERE ' .
            'payslips.payrun_id = $1 ' .
            'ORDER BY ' .
            'payslips.employee_id ASC, payslips.id ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $payrunId
        ]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Eliminate the payslips that are already in the database
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            // For every generated payslip
            for ($i = 0; $i < count($generatedPayslips); $i++) {
                // Is the generated payslip for the same employee as the payslip in the database?
                if ($generatedPayslips[$i]['employee']['id'] == $sqlRow['employee_id']) {
                    // Is the generated payslip for the same period or tax period as the payslip in the database?
                    if ((($generatedPayslips[$i]['taxPeriod']['type'] == $sqlRow['payment_period_code']) &&
                            ($generatedPayslips[$i]['employee']['paymentPeriodEndDay'] == $sqlRow['payment_period_end_day']) &&
                            ($generatedPayslips[$i]['taxPeriod']['taxYear'] == $sqlRow['sars_year']) &&
                            ($generatedPayslips[$i]['taxPeriod']['number'] == $sqlRow['period'])) ||
                        (($generatedPayslips[$i]['fromDate'] == $sqlRow['from_date']) &&
                            ($generatedPayslips[$i]['toDate'] == $sqlRow['to_date']))
                    ) {
                        // Remove the payslip from the array
                        array_splice($generatedPayslips, $i, 1);
                        break;
                    }
                }
            }
        }

        // Are there no new payslips to add?
        if (count($generatedPayslips) < 1) {
            // Nothing to do, the payslip is up-to-date
            echo (json_encode(['ok' => true]));
            return true;
        }

        // Start transaction
        $db->startTransaction();

        // Lock the relevant tables
        $db->paramQuery('LOCK TABLE payslip_items IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payslips IN ACCESS EXCLUSIVE MODE', []);

        // Add the new payslips to the database
        for ($j = 0; $j < count($generatedPayslips); $j++) {
            // Add the payslip to the database
            $sqlQuery =
                'INSERT INTO ' .
                'payslips ( ' .
                'payrun_id, ' .
                'employee_id, ' .
                'period, ' .
                'sars_year, ' .
                'from_date, ' .
                'to_date, ' .
                'status_code, ' .
                'payment_period_code, ' .
                'payment_period_end_day, ' .
                'paye_calculation_type_code, ' .
                'paye_bonus_calculation_type_code ' .
                ') ' .
                'VALUES ( ' .
                '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11 ' .
                ') ' .
                'RETURNING id;';
            $sqlResult = $db->paramQuery($sqlQuery, [
                $payrunId,                                          // payrun_id
                $generatedPayslips[$j]['employee']['id'],           // employee_id
                $generatedPayslips[$j]['taxPeriod']['number'],      // period
                $generatedPayslips[$j]['taxPeriod']['taxYear'],     // sars_year
                $generatedPayslips[$j]['fromDate'],                 // from_date
                $generatedPayslips[$j]['toDate'],                   // to_date
                'NEWX',                                             // status_code
                $generatedPayslips[$j]['taxPeriod']['type'],        // payment_period_code
                $generatedPayslips[$j]['employee']['paymentPeriodEndDay'], // payment_period_end_day
                $payeCalculationTypeCode,
                $payeBonusCalculationTypeCode
            ]);

            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            $sqlRow = $sqlResult->fetchAssociative();
            $payslipId = $sqlRow['id'];

            // Add the payslip items to the database
            for ($k = 0; $k < count($generatedPayslips[$j]['items']); $k++) {
                // Set the accrual date, if any
                $accrualDate = null;

                //Fix $payslips => generatedPayslips to remove "Undefined variable" error
                if (isset($generatedPayslips[$j]['items'][$k]['accrualDate'])) {
                    $accrualDate = $generatedPayslips[$j]['items'][$k]['accrualDate'];
                }

                // Calculate the payslip item total
                $total = null;
                if ($generatedPayslips[$j]['items'][$k]['rate'] !== null) {
                    if ($generatedPayslips[$j]['items'][$k]['units'] !== null) {
                        $total = $generatedPayslips[$j]['items'][$k]['rate'] *
                            $generatedPayslips[$j]['items'][$k]['units'];
                    }
                } else if ($generatedPayslips[$j]['items'][$k]['amount'] !== null) {
                    $total = $generatedPayslips[$j]['items'][$k]['amount'];
                }

                //2025-05-15 Added to eliminate comma error -- Ray
                // $total = (float)$total;

                $sqlQuery =
                    'INSERT INTO ' .
                    'payslip_items ( ' .
                    'payslip_id, ' .
                    'payslip_item_type_code, ' .
                    'description, ' .
                    'accrual_date, ' .
                    'auto_calculate, ' .
                    'units, ' .
                    'rate, ' .
                    'total, ' .
                    'provident_fund_id, ' .
                    'include_in_nett_pay ' .
                    ') ' .
                    'VALUES ( ' .
                    '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10 ' .
                    ') ' .
                    'RETURNING id;';
                $sqlResult = $db->paramQuery($sqlQuery, [
                    $payslipId,                                                 // payslip_id
                    $generatedPayslips[$j]['items'][$k]['type']['code'],        // payslip_item_type_code
                    $generatedPayslips[$j]['items'][$k]['description'],         // description
                    $accrualDate,                                               // accrual_date
                    $generatedPayslips[$j]['items'][$k]['autoCalculate'],       // auto_calculate
                    $generatedPayslips[$j]['items'][$k]['units'],               // units
                    $generatedPayslips[$j]['items'][$k]['rate'],                // rate
                    $total,                                                     // total
                    $generatedPayslips[$j]['items'][$k]['providentFund']['id'], // provident_fund_id
                    $generatedPayslips[$j]['items'][$k]['includeInNettPay']     // include_in_nett_pay
                ]);

                if (!$sqlResult->isValid()) {
                    echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                    return false;
                }
            }
        }

        // Commit the sql transaction
        $db->commitTransaction();

        // Send result
        echo (json_encode(['ok' => true]));
        return true;
    }

    // Function to get all the details of the specified payrun
    //
    // Required Parameters
    //  payrunId        The id of the payrun whose details to get
    //
    // Optional Parameters
    //  payslipStatusCode       Get only the payslips with the specified status code
    //
    // Returns
    //  [
    //      'id',                           // The payrun id
    //      'fromDate',                     // The payrun from date
    //      'toDate',                       // The payrun to date
    //      'createdOn',                    // The date the payrun was created
    //      'processedOn',                  // The date the payrun was processed
    //      'payslips' => [
    //          'id',                       // The payslip id
    //          'employee' => [
    //              'id',                   // The employee's id
    //              'name',                 // The employee's name
    //              'age',                  // The employee's age in years
    //              'paymentPeriod',        // The payment period code
    //              'paymentPeriodEndDay',           // The payment day
    //              'employmentStart',      // The employment start date
    //              'employmentEnd'         // The employment end date
    //          ],
    //          'taxPeriod' => [
    //              'type',                 // The payslip tax period type
    //              'number',               // The payslip tax period number
    //              'taxYear'               // The payslip tax period year
    //          ],
    //          'fromDate',                 // The payslip from date
    //          'toDate',                   // The payslip to date
    //          'items' => [
    //              'id',                   // The payslip item id
    //              'type' => [
    //                  'code',             // The payslip item type code
    //                  'unitCode'          // The payslip item type unit code
    //              ],
    //              'category' => [
    //                  'code'              // The payslip item category code
    //              ],
    //              'description',          // The payslip item description
    //              'accrualDate',          // The payslip item accrual date
    //              'autoCalculate',        // Whether the payslip item should be calculated automatically
    //              'units',                // The payslip item units
    //              'rate',                 // The payslip item rate
    //              'amount',               // The payslip item amount
    //              'includeInNettPay'      // Whether the amount should be included in nett pay
    //          ]
    //      ]
    //  ]
    public function get($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [
            'payslipStatusCode' => null
        ];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],

            // Optional parameters
            'payslipStatusCode' => ['type' => Json::TYPE_STRING, 'required' => false, 'nullable' => true]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payslipSqlParams = [];

        // Build where clause if a search string was given
        $payslipSqlParams[] = $data['payrunId'];
        $payslipsWhereClause = 'WHERE payslips.payrun_id = $' . count($payslipSqlParams) . ' ';

        // Was a payslip status code specified?
        if ($data['payslipStatusCode'] !== null) {
            $payslipSqlParams[] = $data['payslipStatusCode'];
            $payslipsWhereClause = $payslipsWhereClause . ' AND payslips.status_code = $' . count($payslipSqlParams) . ' ';
        }

        // Load the payrun from the payruns table
        $sqlQuery =
            'SELECT ' .
            'payruns.description, ' .
            'payruns.from_date, ' .
            'payruns.to_date, ' .
            'payruns.created_on, ' .
            'payruns.processed_on ' .
            'FROM ' .
            'payruns ' .
            'WHERE ' .
            'payruns.id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$data['payrunId']]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Check if the payrun was found
        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $data['payrunId'] . '\' not found.']));
            return false;
        }

        // Create payrun details
        $sqlRow = $sqlResult->fetchAssociative();

        $payrun = [
            'id' => $data['payrunId'],
            'description' => $sqlRow['description'],
            'fromDate' => $sqlRow['from_date'],
            'toDate' => $sqlRow['to_date'],
            'createdOn' => $sqlRow['created_on'],
            'processedOn' => $sqlRow['processed_on'],
            'payslips' => []
        ];

        // Get all the payslips for the payrun
        $payslipQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.period, ' .
            'payslips.sars_year, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.status_code, ' .
            'payslip_status_codes.name AS status_name, ' .
            'payslips.payment_period_code, ' .
            'payslips.payment_period_end_day, ' .
            'payslips.paye_bonus_calculation_type_code, ' .
            'payslips.employee_id, ' .
            'payslips.is_encrypted,' .
            'employees.first_name AS employee_first_name, ' .
            'employees.last_name AS employee_last_name, ' .
            'employees.alias AS employee_alias, ' .
            'employees.code AS emp_code, ' .
            'employees.id_number, ' .
            'employees.passport_number, ' .
            'EXTRACT(YEAR FROM age(payslips.to_date, employees.date_of_birth)) AS employee_age, ' .
            'employees.employment_start_date, ' .
            'employees.employment_end_date, ' .
            'employees.email_address, ' .
            'COALESCE(wallet_subscriptions.subscribed, FALSE) AS subscription_status ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payslip_status_codes ON payslip_status_codes.code = payslips.status_code ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'wallet_subscriptions ON wallet_subscriptions.employee_id = employees.id ' .
            $payslipsWhereClause .
            'ORDER BY employees.alias ASC, payslips.employee_id ASC, payslips.id ASC;';
        $payslipResult = $db->paramQuery($payslipQuery, $payslipSqlParams);
        if (!$payslipResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Set the payslip details
        $payslips = [];
        while ($payslipRow = $payslipResult->fetchAssociative()) {
            $payslips[] = [
                'id' => $payslipRow['id'],
                'is_encrypted' => (bool)$payslipRow['is_encrypted'],
                'statusCode' => $payslipRow['status_code'],
                'statusName' => $payslipRow['status_name'],
                'employee' => [
                    'id' => $payslipRow['employee_id'],
                    'empCode' => $payslipRow['emp_code'],
                    'idNumber' => $payslipRow['id_number'],
                    'passportNumber' => $payslipRow['passport_number'],
                    'name' => $payslipRow['employee_alias'],
                    'employeeName' => $payslipRow['employee_first_name'],
                    'employeeSurname' => $payslipRow['employee_last_name'],
                    'age' => $payslipRow['employee_age'],
                    'paymentPeriodEndDay' => $payslipRow['payment_period_end_day'],
                    'emailAddress' => $payslipRow['email_address'],
                    'wallet_subscription_status' => $payslipRow['subscription_status'],
                ],
                'taxPeriod' => [
                    'type' => $payslipRow['payment_period_code'],
                    'number' => $payslipRow['period'],
                    'taxYear' => $payslipRow['sars_year']
                ],
                'payeBonusCalculationTypeCode' => $payslipRow['paye_bonus_calculation_type_code'],
                'fromDate' => $payslipRow['from_date'],
                'toDate' => $payslipRow['to_date'],
                'items' => []
            ];

            $employeeId = $payslipRow['employee_id'];

            // Get all the items for the specified payslip
            $itemQuery =
                'SELECT DISTINCT ' .
                'payslip_items.id, ' .
                'payslip_items.payslip_item_type_code, ' .
                'payslip_item_types.payslip_item_unit_code, ' .
                'payslip_item_types.payslip_category_code, ' .
                'payslip_items.description, ' .
                'payslip_items.accrual_date, ' .
                'payslip_items.auto_calculate, ' .
                'payslip_items.units, ' .
                'payslip_items.rate, ' .
                'payslip_items.total, ' .
                'payslip_items.provident_fund_id, ' .
                'payslip_items.include_in_nett_pay, ' .
                'payslip_categories AS payslip_category_name, ' .
                'payslip_categories.code, ' .
                'array_position(ARRAY[\'INCO\',\'DEDU\',\'CONT\',\'FBEN\',\'ALLO\'], payslip_categories.code::text) AS custom_sort ' .
                'FROM ' .
                'payslip_items ' .
                'LEFT JOIN ' .
                'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
                'LEFT JOIN ' .
                'payslip_categories ON payslip_item_types.payslip_category_code = payslip_categories.code ' .
                'WHERE ' .
                'payslip_items.payslip_id = $1 ' .
                'ORDER BY custom_sort, payslip_items.payslip_item_type_code ASC, payslip_items.description ASC;';
            $itemResult = $db->paramQuery($itemQuery, [
                $payslipRow['id']
            ]);
            if (!$itemResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            // Set the payslip item details
            //Provident Fund
            $items = [];
            while ($itemRow = $itemResult->fetchAssociative()) {
                $units = $itemRow['units'];
                if ($units !== null) $units = doubleval($units);

                $rate = $itemRow['rate'];
                if ($rate !== null) $rate = doubleval($rate);

                $amount = $itemRow['total'];
                if ($amount !== null) $amount = doubleval($amount);

                $providentFundId = $itemRow['provident_fund_id'];
                $employeeAmount = null;
                $employerAmount = null;
                $rfiItems = [];

                // Is it a provident fund item?
                if ($providentFundId !== null) {
                    // Load the provident fund details
                    $providentFundQuery =
                        'SELECT ' .
                        'provident_funds.id, ' .
                        'provident_funds.name, ' .
                        'provident_funds.provident_fund_calculation_type_code, ' .
                        'provident_funds.employee_amount, ' .
                        'provident_funds.employer_amount, ' .
                        'provident_funds.category_factor, ' .
                        'provident_funds.is_active ' .
                        'FROM ' .
                        'provident_funds ' .
                        'LEFT JOIN ' .
                        'provident_fund_calculation_types ON provident_fund_calculation_types.code = provident_funds.provident_fund_calculation_type_code ' .
                        'WHERE ' .
                        'provident_funds.is_active IS TRUE AND ' .
                        'provident_funds.id = $1 ' .
                        'ORDER BY ' .
                        'provident_funds.name ASC;';
                    $providentResult = $db->paramQuery($providentFundQuery, [$providentFundId]);
                    if (!$providentResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }

                    $providentFundRow = $providentResult->fetchAssociative();
                    $employeeAmount = doubleval($providentFundRow['employee_amount']);
                    $employerAmount = doubleval($providentFundRow['employer_amount']);

                    // Is the provident fund calculation based on retirement fund income items?
                    if ($providentFundRow['provident_fund_calculation_type_code'] === 'PRFI') {
                        // Get all the relevant retirement fund income items
                        $rfiItemSqlQuery =
                            'SELECT ' .
                            'payslip_config_items.payslip_item_type_code, ' .
                            'employee_rfi_items.percentage ' .
                            'FROM ' .
                            'payslip_config_items ' .
                            'LEFT JOIN ' .
                            'employee_rfi_items ON employee_rfi_items.payslip_config_item_id = payslip_config_items.id AND ' .
                            'employee_rfi_items.provident_fund_id = $1 ' .
                            'WHERE ' .
                            'employee_rfi_items.id IS NOT NULL AND ' .
                            'payslip_config_items.employee_id = $2;';
                        $rfiItemSqlResult = $db->paramQuery($rfiItemSqlQuery, [$providentFundId, $employeeId]);
                        if (!$rfiItemSqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }

                        while ($rfiItemSqlRow = $rfiItemSqlResult->fetchAssociative()) {
                            $rfiItems[] = [
                                'payslipItemTypeCode'  => $rfiItemSqlRow['payslip_item_type_code'],
                                'percentage' => $rfiItemSqlRow['percentage']
                            ];
                        }
                    }
                }

                $items[] = [
                    'id' => $itemRow['id'],
                    'type' => [
                        'code' => $itemRow['payslip_item_type_code'],
                        'unitCode' => $itemRow['payslip_item_unit_code'],
                    ],
                    'category' => [
                        'code' => $itemRow['payslip_category_code'],
                        'name' => $itemRow['payslip_category_name']
                    ],
                    'providentFund' => [
                        'id' => $providentFundId,
                        'employeeAmount' => $employeeAmount,
                        'employerAmount' => $employerAmount,
                        'rfiItems' => $rfiItems
                    ],
                    'loan' => [
                        'id' => null
                    ],
                    'description' => $itemRow['description'],
                    'accrualDate' => $itemRow['accrual_date'],
                    'autoCalculate' => $itemRow['auto_calculate'],
                    'units' => $units,
                    'rate' => $rate,
                    'amount' => $amount,
                    'includeInNettPay' => $itemRow['include_in_nett_pay']
                ];
            }

            // Add the payslip items to the payslip
            $payslips[count($payslips) - 1]['items'] = $items;
        }

        // // Is the payrun not processed?
        // if( $payrun['processedOn'] == null ) {
        //     // Get the PAYE Calculation method for the company
        //     $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        //     $sqlResult = $db->paramQuery($sqlQuery, []);
        //     if( !$sqlResult->isValid() ) {
        //         echo( json_encode(['ok' => false, 'error' => 'Database error.']) );
        //         return false;
        //     }

        //     if( $sqlResult->getRowCount() !== 1 ) {
        //         echo( json_encode(['ok' => false, 'error' => 'Company details not found.']) );
        //         return false;
        //     }

        //     $sqlRow = $sqlResult->fetchAssociative();
        //     $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
        //     $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        //     // Re-calculate the payslips
        //     $result = $this->recalculatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $payslips);
        //     if( $result['ok'] !== true ) {
        //         echo( json_encode(['ok' => false, 'error' => $result['error']]) );
        //         return false;
        //     }
        //     $payslips = $result['payslips'];
        // }

        // Add the payslips to the payrun
        $payrun['payslips'] = $payslips;

        // Send result
        echo (json_encode(['ok' => true, 'payrun' => $payrun]));
        return true;
    }

    public function getPayeOverDeductionCredit($data, $user, $db)
    {
        // ---------------------------
        // Validation section
        // ---------------------------

        #Set content type header
        header('Content-Type: application/json');

        # Set default parameter values
        $defaults = [
            'payslipStatusCode' => null
        ];

        # Merges the $defaults array with the $data array, removing any duplicates.
        Json::copy($defaults, $data);

        # Validates the structure of the $data array
        $validationResult = Json::validate($data, [

            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
            // Optional parameters
            'payslipStatusCode' => ['type' => Json::TYPE_STRING, 'required' => false, 'nullable' => true]

        ]);

        # Error message for failed validation
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        // ---------------------------
        // Payrun Query section
        // ---------------------------

        $payslipSqlParams = [];
        # stores the payrundId as a parameter
        $payslipSqlParams[] = $data['payrunId'];
        # Builds the WHERE clause using the parameter
        $payslipsWhereClause = 'WHERE payslips.payrun_id = $' . count($payslipSqlParams) . ' ';
        # Was a payslip status code specified?
        if ($data['payslipStatusCode'] !== null) {
            $payslipSqlParams[] = $data['payslipStatusCode'];
            $payslipsWhereClause = $payslipsWhereClause . ' AND payslips.status_code = $' . count($payslipSqlParams) . ' ';
        }

        #Load the payrun from the payruns table
        $sqlQuery =
            'SELECT ' .
            'payruns.description, ' .
            'payruns.from_date, ' .
            'payruns.to_date, ' .
            'payruns.created_on, ' .
            'payruns.processed_on ' .
            'FROM ' .
            'payruns ' .
            'WHERE ' .
            'payruns.id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$data['payrunId']]);
        # Validates the results returned by the query
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }
        #Check if the payrun was found
        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $data['payrunId'] . '\' not found.']));
            return false;
        }
        #Takes all of the values returned and stores it in the $payrun array
        $sqlRow = $sqlResult->fetchAssociative();
        $payrun = [
            'id' => $data['payrunId'],
            'description' => $sqlRow['description'],
            'fromDate' => $sqlRow['from_date'],
            'toDate' => $sqlRow['to_date'],
            'createdOn' => $sqlRow['created_on'],
            'processedOn' => $sqlRow['processed_on'],
            'payslips' => []
        ];

        // ---------------------------
        // Payslip Query section
        // ---------------------------

        $payslipQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.period, ' .
            'payslips.sars_year, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.status_code, ' .
            'payslip_status_codes.name AS status_name, ' .
            'payslips.payment_period_code, ' .
            'payslips.payment_period_end_day, ' .
            'payslips.paye_bonus_calculation_type_code, ' .
            'payslips.employee_id, ' .
            'employees.first_name AS employee_first_name, ' .
            'employees.last_name AS employee_last_name, ' .
            'employees.alias AS employee_alias, ' .
            'EXTRACT(YEAR FROM age(payslips.to_date, employees.date_of_birth)) AS employee_age, ' .
            'employees.employment_start_date, ' .
            'employees.employment_end_date, ' .
            'employees.email_address ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payslip_status_codes ON payslip_status_codes.code = payslips.status_code ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            $payslipsWhereClause .
            'ORDER BY employees.alias ASC, payslips.employee_id ASC, payslips.id ASC;';
        $payslipResult = $db->paramQuery($payslipQuery, $payslipSqlParams);

        # Validates the results returned by the query
        if (!$payslipResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        #Takes the results returned and stores it in the $payslips array. 
        // $OD = [];
        $ODC = [];
        $ODDebit = [];
        // $ODCreditBalance = [];
        // $runningTotal = 0;
        $payslips = [];
        while ($payslipRow = $payslipResult->fetchAssociative()) {
            $payslips[] = [
                'id' => $payslipRow['id'],
                'statusCode' => $payslipRow['status_code'],
                'statusName' => $payslipRow['status_name'],
                'employee' => [
                    'id' => $payslipRow['employee_id'],
                    'name' => $payslipRow['employee_alias'],
                    'age' => $payslipRow['employee_age'],
                    'paymentPeriodEndDay' => $payslipRow['payment_period_end_day'],
                    'emailAddress' => $payslipRow['email_address']
                ],
                'taxPeriod' => [
                    'type' => $payslipRow['payment_period_code'],
                    'number' => $payslipRow['period'],
                    'taxYear' => $payslipRow['sars_year']
                ],
                'payeBonusCalculationTypeCode' => $payslipRow['paye_bonus_calculation_type_code'],
                'fromDate' => $payslipRow['from_date'],
                'toDate' => $payslipRow['to_date'],
                'items' => []
            ];

            // ---------------------------
            // Payslip-Items Query section
            // ---------------------------

            # Queries and returns all of the payslip item
            $itemQuery =
                'SELECT DISTINCT ' .
                'payslip_items.id, ' .
                'payslip_items.payslip_item_type_code, ' .
                'payslip_item_types.payslip_item_unit_code, ' .
                'payslip_item_types.payslip_category_code, ' .
                'payslip_items.description, ' .
                'payslip_items.accrual_date, ' .
                'payslip_items.auto_calculate, ' .
                'payslip_items.units, ' .
                'payslip_items.rate, ' .
                'payslip_items.total, ' .
                'payslip_items.provident_fund_id, ' .
                'payslip_items.include_in_nett_pay, ' .
                'payslip_categories AS payslip_category_name, ' .
                'payslip_categories.code, ' .
                'array_position(ARRAY[\'INCO\',\'DEDU\',\'CONT\',\'FBEN\',\'ALLO\'], payslip_categories.code::text) AS custom_sort ' .
                'FROM ' .
                'payslip_items ' .
                'LEFT JOIN ' .
                'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
                'LEFT JOIN ' .
                'payslip_categories ON payslip_item_types.payslip_category_code = payslip_categories.code ' .
                'WHERE ' .
                'payslip_items.payslip_id = $1 ' .
                'ORDER BY custom_sort, payslip_items.payslip_item_type_code ASC, payslip_items.description ASC;';
            $itemResult = $db->paramQuery($itemQuery, [
                $payslipRow['id']
            ]);

            # Validates the results returned by the query
            if (!$itemResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            #Takes the results returned and stores it in the $payslips array.
            $items = [];
            while ($itemRow = $itemResult->fetchAssociative()) {
                $units = $itemRow['units'];
                if ($units !== null) $units = doubleval($units);

                $rate = $itemRow['rate'];
                if ($rate !== null) $rate = doubleval($rate);

                $amount = $itemRow['total'];
                if ($amount !== null) $amount = doubleval($amount);

                $providentFundId = $itemRow['provident_fund_id'];
                $employeeAmount = null;
                $employerAmount = null;
                $rfiItems = [];

                # Is it a provident fund item?
                if ($providentFundId !== null) {
                    // ---------------------------
                    // Item-Fund Query section
                    // ---------------------------
                    #Load the provident fund details
                    $providentFundQuery =
                        'SELECT ' .
                        'provident_funds.id, ' .
                        'provident_funds.name, ' .
                        'provident_funds.provident_fund_calculation_type_code, ' .
                        'provident_funds.employee_amount, ' .
                        'provident_funds.employer_amount, ' .
                        'provident_funds.category_factor, ' .
                        'provident_funds.is_active ' .
                        'FROM ' .
                        'provident_funds ' .
                        'LEFT JOIN ' .
                        'provident_fund_calculation_types ON provident_fund_calculation_types.code = provident_funds.provident_fund_calculation_type_code ' .
                        'WHERE ' .
                        'provident_funds.is_active IS TRUE AND ' .
                        'provident_funds.id = $1 ' .
                        'ORDER BY ' .
                        'provident_funds.name ASC;';
                    $providentResult = $db->paramQuery($providentFundQuery, [$providentFundId]);

                    # Validates the results returned by the query
                    if (!$providentResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }
                    # stores the results return in the following variables: $employeeAmount, $employerAmount, $rfiItems[]
                    $providentFundRow = $providentResult->fetchAssociative();
                    $employeeAmount = doubleval($providentFundRow['employee_amount']);
                    $employerAmount = doubleval($providentFundRow['employer_amount']);

                    # Is the provident fund calculation based on retirement fund income items? 
                    if ($providentFundRow['provident_fund_calculation_type_code'] === 'PRFI') {

                        # Get all the relevant retirement fund income items
                        $rfiItemSqlQuery =
                            'SELECT ' .
                            'payslip_config_items.payslip_item_type_code, ' .
                            'employee_rfi_items.percentage ' .
                            'FROM ' .
                            'payslip_config_items ' .
                            'LEFT JOIN ' .
                            'employee_rfi_items ON employee_rfi_items.payslip_config_item_id = payslip_config_items.id AND ' .
                            'employee_rfi_items.provident_fund_id = $1 ' .
                            'WHERE ' .
                            'employee_rfi_items.id IS NOT NULL AND ' .
                            'payslip_config_items.employee_id = $2;';

                        // 2025-04-25 Ray King - changed $employeeId to $payslipRow['employee_id']
                        $rfiItemSqlResult = $db->paramQuery($rfiItemSqlQuery, [$providentFundId, $payslipRow['employee_id']]);

                        # Validates the results returned by the query
                        if (!$rfiItemSqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }
                        while ($rfiItemSqlRow = $rfiItemSqlResult->fetchAssociative()) {
                            $rfiItems[] = [
                                'payslipItemTypeCode'  => $rfiItemSqlRow['payslip_item_type_code'],
                                'percentage' => $rfiItemSqlRow['percentage']
                            ];
                        }
                    }
                }

                # Stores all of the results from the Item Query & Item-Fund Query section into the items array.
                $items[] = [
                    'id' => $itemRow['id'],
                    'type' => [
                        'code' => $itemRow['payslip_item_type_code'],
                        'unitCode' => $itemRow['payslip_item_unit_code'],
                    ],
                    'category' => [
                        'code' => $itemRow['payslip_category_code'],
                        'name' => $itemRow['payslip_category_name']
                    ],
                    'providentFund' => [
                        'id' => $providentFundId,
                        'employeeAmount' => $employeeAmount,
                        'employerAmount' => $employerAmount,
                        'rfiItems' => $rfiItems
                    ],
                    'loan' => [
                        'id' => null
                    ],
                    'description' => $itemRow['description'],
                    'accrualDate' => $itemRow['accrual_date'],
                    'autoCalculate' => $itemRow['auto_calculate'],
                    'units' => $units,
                    'rate' => $rate,
                    'amount' => $amount,
                    'includeInNettPay' => $itemRow['include_in_nett_pay']
                ];
            }
            # Appends the  items array to the $payslips array.
            $payslips[count($payslips) - 1]['items'] = $items;

            // ---------------------------
            // PAYE Over Dedcution && Tax Correction section
            // ---------------------------

            # Gets the nessesseray data from the payslips query for the PAYE Over Dedcution && Tax Correction section.
            $employeeId = $payslipRow['employee_id'];
            $pID = $payslipRow['id'];
            $sarsYear = $payslipRow['sars_year'];
            $generatedPayslips = $payslips;
            $payeBonusCalculationTypeCode = $payslipRow['paye_bonus_calculation_type_code'];
            # Calls the calculatePayeOverDeductionCorrection() function that calculates the overdeduction  && Tax Correction
            # and returns the results
            $taxCorrectionResult = $this->calculatePayeOverDeductionCorrection($db, $employeeId, $pID, $sarsYear, $generatedPayslips);

            if ($taxCorrectionResult['ok'] === true) {
                #Takes the overdeduction amount with the payslips id and adds it to the $OD array
                // $ODvalues = $taxCorrectionResult['overDeductionAmount'];
                // foreach ($ODvalues as $key => $value) {
                //     $OD[$employeeId][$key] = $value;
                // }
                #Takes the overdeductionDebit amount with the payslips id and adds it to the $ODDebit array
                $ODDebitValues = $taxCorrectionResult['overDeductionDebits'];
                foreach ($ODDebitValues as $key => $value) {
                    $ODDebit[$employeeId][$key] = $value;
                }
                $newODCValues = $taxCorrectionResult['newODC'];
                foreach ($newODCValues as $key => $value) {
                    $ODC[$employeeId][$key] = $value;
                }
            } else {
                echo json_encode(['ok' => false, 'error' => $taxCorrectionResult['error']]);
                return false;
            }
        }
        #Loops throught the OD array and calculates the running total, then adds the running total to the ODCreditBalance array
        // foreach ($OD as $topKey => $nestedArray) {
        //     $runningTotal = 0;
        //     $ODCreditBalance[$topKey] = [];
        //     foreach ($nestedArray as $key => $value) {
        //         $ODCreditBalance[$topKey][$key] = $value + $runningTotal;
        //         $runningTotal = $ODCreditBalance[$topKey][$key];
        //     }
        // }
        // #loops through the ODDebit array
        // foreach ($ODDebit as $employeeId => $debits) {
        //     #Checks if the employee ID's exists
        //     if (!isset($ODCreditBalance[$employeeId])) {
        //         continue;
        //     }
        //     #references the $ODCreditBalance array
        //     $credits = &$ODCreditBalance[$employeeId];
        //     #Sorts the array according to its payslip ids
        //     ksort($credits, SORT_NUMERIC);
        //     #loops through the ODDebit array inner array values, takes the Debit amount, and subtracts is from the OD balance amount
        //     foreach ($debits as $debitPayslipId => $debitAmount) {
        //         foreach ($credits as $creditPayslipId => &$creditValue) {
        //             if ($creditPayslipId > $debitPayslipId) {
        //                 $creditValue -= $debitAmount;
        //             }
        //         }
        //         unset($creditValue); 
        //     }
        // }
        # appends all the information to the payrun
        $payrun['newODC'] = $ODC;
        // $payrun['OverDeductionCredit'] = $ODCreditBalance;
        $payrun['OverDeductionDebit'] = $ODDebit;
        $payrun['payslips'] = $payslips;

        // Send result
        echo (json_encode(['ok' => true, 'payrun' => $payrun]));
        return true;
    }

    // Over Deduction "use available credit" pop-up with Annual Payment selection (add payslip item)
    // Function to get Over Deduction values from db to calculate OD Credit Balance of payslips, per employee, per current SARS year
    // Uses calculateOverDeductionBalance()-helper function
    public function getOverDeductionBalance($data, $user, $db)
    {
        header('Content-Type: application/json');

        $validationResult = Json::validate($data, [
            'employeeId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
            'sarsYear'   => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
            'toDate'     => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
            'excludePayrunId' => ['type' => Json::TYPE_INT, 'required' => false, 'nullable' => true]
        ]);

        if ($validationResult !== true) {
            echo json_encode(['ok' => false, 'error' => $validationResult]);
            return false;
        }

        //Exclude current payrun's id from db to ensure "saved" (unprocessed) payrun isn't included
        $excludePayrunId = $data['excludePayrunId'] ?? null;

        // Debugging:
        // error_log('Exclude payrunId: ' . var_export($excludePayrunId, true));
        // error_log('DATA: ' . print_r($data, true));

        $result = $this->calculateOverDeductionBalance(
            $db,
            $data['employeeId'],
            $data['sarsYear'],
            $data['toDate'],
            $excludePayrunId
        );

        echo json_encode([
            'ok' => true,
            'availableBalance' => $result['availableBalance']
        ]);

        return true;
    }

    // Function to list payruns
    //
    // Required Parameters
    //  None
    //
    // Optional Parameters
    //  searchString            A string value that is used to filter the result 
    //  limit                   The maximum number of rows to return
    //  offset                  The offeset value of the result
    //  sortList                An array of items indicating the order the list should be sorted
    public function getList($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [
            'searchString' => '',
            'limit' => null,
            'offset' => null,
            'sortList' => null,
            'departmentId' => null
        ];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Optional parameters
            'searchString' => ['type' => Json::TYPE_STRING, 'required' => false, 'nullable' => false],
            'limit' => ['type' => Json::TYPE_INT, 'required' => false, 'nullable' => true],
            'offset' => ['type' => Json::TYPE_INT, 'required' => false, 'nullable' => true],
            'sortList' => ['type' => Json::TYPE_ARRAY, 'required' => false, 'nullable' => true, 'rules' => [
                ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                    'dataIndex' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => true],
                    'order' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
                ]]
            ]],
            'departmentId' => ['type' => Json::TYPE_INT, 'required' => false, 'nullable' => true]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $sqlParams = [];

        // Build where clause if a search string was given
        $whereClause = '';
        if (isset($data['searchString']) && $data['searchString'] !== '') {
            $sqlParams[] = $data['searchString'];
            $whereClause = $whereClause . ' WHERE (CAST(payruns.from_date AS VARCHAR) ILIKE \'%\' || $' . count($sqlParams) . ' || \'%\' ';
            $whereClause = $whereClause . ' OR CAST(payruns.to_date AS VARCHAR) ILIKE \'%\' || $' . count($sqlParams) . ' || \'%\' ';
            $whereClause = $whereClause . ' OR departments.name ILIKE \'%\' || $' . count($sqlParams) . ' || \'%\' ';
            $whereClause = $whereClause . ' OR payruns.description ILIKE \'%\' || $' . count($sqlParams) . ' || \'%\' ) ';
        }

        // Was a sort list specified?
        $sortClause = '';
        if (isset($data['sortList'])) {
            // For every item in the sort list
            foreach ($data['sortList'] as $sortItem) {
                // Was a valid sort order specified?
                if ($sortItem['order'] !== 'ASC' && $sortItem['order'] !== 'DESC') {
                    echo (json_encode(['ok' => false, 'error' => 'Invalid sort order specified']));
                    return false;
                }

                // Setup the column to sort by
                $column = '';
                switch ($sortItem['dataIndex']) {
                    case 'description':
                        $column = 'payruns.description';
                        break;
                    case 'departmentName':
                        $column = 'departments.name';
                        break;
                    case 'fromDate':
                        $column = 'payruns.from_date';
                        break;
                    case 'toDate':
                        $column = 'payruns.to_date';
                        break;
                    case 'createdOn':
                        $column = 'payruns.created_on';
                        break;
                    case 'isProcessed':
                        $column = 'CASE WHEN payruns.processed_on IS NULL THEN \'N\' ELSE \'Y\' END';
                        break;
                    case 'processedOn':
                        $column = 'payruns.processed_on';
                        break;
                    case 'exportedOn':
                        $column = 'export_history.exported_on::timestamp::date';
                        break;
                    default:
                        echo (json_encode(['ok' => false, 'error' => 'Invalid sort column specified']));
                        return false;
                }

                // Build the sort clause
                if ($sortClause === '') {
                    $sortClause = 'ORDER BY ';
                } else {
                    $sortClause = $sortClause . ', ';
                }
                $sortClause = $sortClause . $column . ' ' . $sortItem['order'];
            }
        }

        // Should a departmentId filter be added?
        if (isset($data['departmentId']) && $data['departmentId'] !== '') {
            if ($whereClause === '')
                $whereClause = 'WHERE ';
            else
                $whereClause = $whereClause . 'AND ';
            $sqlParams[] = $data['departmentId'];
            $whereClause = $whereClause . ' departments.id = $' . count($sqlParams);
        }

        // Process limit offset
        $limitOffset = '';
        if ($data['limit'] !== null) {
            $sqlParams[] = $data['limit'];
            $limitOffset = $limitOffset . 'LIMIT $' . count($sqlParams) . ' ';
        }

        // Add offset if given
        if ($data['offset'] !== null) {
            $sqlParams[] = $data['offset'];
            $limitOffset = $limitOffset . 'OFFSET $' . count($sqlParams) . ' ';
        }

        // Load all employees from the employees table
        $sqlQuery =
            'WITH export_history AS ( ' .
            'SELECT ' .
            'payrun_id, MAX(exported_on) AS exported_on ' .
            'FROM ' .
            'accounting_export_history ' .
            'GROUP BY ' .
            'payrun_id ' .
            ') ' .
            'SELECT DISTINCT ' .
            'payruns.id, ' .
            'payruns.description, ' .
            'payruns.from_date, ' .
            'payruns.to_date, ' .
            'payruns.department_id, ' .
            'departments.name AS department_name, ' .
            'payruns.created_on, ' .
            'CASE WHEN payruns.processed_on IS NULL THEN \'N\' ELSE \'Y\' END, ' .
            'payruns.processed_on, ' .
            'export_history.exported_on::timestamp::date AS exported_on ' .
            'FROM ' .
            'payruns ' .
            'LEFT JOIN ' .
            'departments ON departments.id = payruns.department_id ' .
            'LEFT JOIN ' .
            'export_history ON export_history.payrun_id = payruns.id ' .
            $whereClause . ' ' .
            $sortClause . ' ' .
            $limitOffset;
        $sqlResult = $db->paramQuery($sqlQuery, $sqlParams);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Create payruns array
        $payruns = [];
        while ($sqlRow = $sqlResult->fetchAssociative()) {

            $isProcessed = false;
            if ($sqlRow['processed_on'] !== null) $isProcessed = true;

            $payruns[] = [
                'id' => $sqlRow['id'],
                'description' => $sqlRow['description'],
                'fromDate' => $sqlRow['from_date'],
                'toDate' => $sqlRow['to_date'],
                'departmentId' => $sqlRow['department_id'],
                'departmentName' => $sqlRow['department_name'],
                'createdOn' => $sqlRow['created_on'],
                'isProcessed' => $isProcessed,
                'processedOn' => $sqlRow['processed_on'],
                'exportedOn' => $sqlRow['exported_on']
            ];
        }

        // Send result
        echo (json_encode([
            'ok' => true,
            'payruns' => $payruns
        ]));

        return true;
    }

    // Function to to update the specified payrun's details
    //
    // Required Parameters
    //  payrun                An array describing the payrun
    //
    //  payrun = [
    //      'id',                       // The payrun id
    //      'payslips' => [
    //          'id',                   // The id of the payslip to edit
    //          'delete',               // Whether the payslip should be deleted (true or false) [optional]
    //          'employee' => [
    //              'id',               // The id of the payslip employee
    //          ],
    //          'taxPeriod' => [
    //              'number',           // The payslip tax period number
    //              'taxYear'           // The payslip tax period year
    //          ],
    //          'fromDate',             // The payslip from date
    //          'toDate',               // The payslip to date
    //          'items' => [
    //              'id',               // The id of the item to edit (null indicates a new item)
    //              'delete',           // Whether the item should be deleted (true or false) [optional]
    //              'type' => [
    //                  'code'          // The payslip item type code
    //              ],
    //              'description',      // The payslip item description
    //              'accrualDate',      // The payslip item accrual date
    //              'autoCalculate',    // Should the payslip item be calculated automatically (true or false)
    //              'units',            // The payslip item units
    //              'rate',             // The payslip item rate
    //              'amount',           // The payslip item amount
    //              'includeInNettPay'  // Whether the amount should be included in nett pay
    //          ]
    //      ]
    //  ]
    //
    public function update($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            'payrun' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                'delete' => ['type' => Json::TYPE_BOOL, 'required' => false, 'nullable' => false],
                'payslips' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                    ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                        'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true],
                        'is_encrypted' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false],
                        'delete' => ['type' => Json::TYPE_BOOL, 'required' => false, 'nullable' => false],
                        'statusCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
                        'fromDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
                        'toDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
                        'employee' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                            'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                        ]],
                        'taxPeriod' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                            'number' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                            'taxYear' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]
                        ]],
                        'items' => ['type' => Json::TYPE_ARRAY, 'required' => false, 'nullable' => false, 'rules' => [
                            ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true],
                                'delete' => ['type' => Json::TYPE_BOOL, 'required' => false, 'nullable' => false],
                                'type' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                    'code' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
                                ]],
                                'providentFund' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                    'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true],
                                    'employeeAmount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                                    'employerAmount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                                    'rfiItems' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                                        ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                            'payslipItemTypeCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
                                            'percentage' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => false]
                                        ]]
                                    ]]
                                ]],
                                'loan' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                    'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true]
                                ]],
                                'accrualDate' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => true],
                                'description' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => false],
                                'autoCalculate' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false],
                                'units' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                                'rate' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                                'amount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                                'includeInNettPay' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false]
                            ]]
                        ]]
                    ]]
                ]]
            ]]
        ]);

        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrun = $data['payrun'];
        $payrunId = $payrun['id'];

        // Try to find the specified payrun
        $sqlQuery = 'SELECT processed_on FROM payruns WHERE id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() != 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        if ($sqlRow['processed_on'] !== null) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' cannot be updated because it has already been processed.']));
            return false;
        }

        // Get the PAYE Calculation method for the company
        $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
        $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        // Start transaction
        $db->startTransaction();

        // Lock the payslips and payslip_items tables
        $db->paramQuery('LOCK TABLE payslip_items IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payslips IN ACCESS EXCLUSIVE MODE', []);

        // Sort the payslips by employee id and date
        array_multisort(
            array_column($payrun['payslips'], 'employee'),
            SORT_ASC,
            array_column($payrun['payslips'], 'toDate'),
            SORT_ASC,
            $payrun['payslips']
        );

        // echo( json_encode(['ok' => false, 'error' => print_r($payrun['payslips'])]) );
        // return false;

        // For every payslip
        foreach ($payrun['payslips'] as $payslip) {
            $payslipId = $payslip['id'];

            // Debugging:
            // error_log('Update received is_encrypted: ' . json_encode($payslip['is_encrypted']));


            // Was no payslip id specified?
            if ($payslipId == null) {
                // Add the payslip to the database
                $sqlQuery =
                    'INSERT INTO ' .
                    'payslips ( ' .
                    'payrun_id, ' .
                    'employee_id, ' .
                    'period, ' .
                    'sars_year, ' .
                    'from_date, ' .
                    'to_date, ' .
                    'status_code, ' .
                    'payment_period_code, ' .
                    'payment_period_end_day, ' .
                    'paye_calculation_type_code, ' .
                    'paye_bonus_calculation_type_code, ' .
                    'is_encrypted ' .
                    ') ' .
                    'VALUES ( ' .
                    '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12 ' .
                    ') ' .
                    'RETURNING id;';
                $sqlResult = $db->paramQuery($sqlQuery, [
                    $payrunId,                          // payrun_id
                    $payslip['employee']['id'],         // employee_id
                    $payslip['taxPeriod']['number'],    // period
                    $payslip['taxPeriod']['taxYear'],   // sars_year
                    $payslip['fromDate'],               // from_date
                    $payslip['toDate'],                 // to_date
                    $payslip['statusCode'],             // status_code
                    $payslip['taxPeriod']['type'],      // payment_period_code
                    $payslip['employee']['paymentPeriodEndDay'],  // payment_period_end_day
                    $payeCalculationTypeCode,
                    $payeBonusCalculationTypeCode,
                    (bool)$payslip['is_encrypted']
                ]);

                if (!$sqlResult->isValid()) {
                    echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                    return false;
                }

                $sqlRow = $sqlResult->fetchAssociative();
                $payslipId = $sqlRow['id'];

                // Were no items specified?
                if (!array_key_exists('items', $payslip)) {
                    // Go to next payslip, if any
                    continue;
                }

                // Add the payslip items to the database
                foreach ($payslip['items'] as $item) {
                    // Set the accrual date, if any
                    $accrualDate = null;
                    if (isset($item['accrualDate'])) {
                        $accrualDate = $item['accrualDate'];
                    }

                    // Calculate the payslip item total
                    $total = null;
                    if ($item['rate'] !== null) {
                        if ($item['units'] !== null) {
                            $total = $item['rate'] * $item['units'];
                        }
                    } else if ($item['amount'] !== null) {
                        $total = $item['amount'];
                    }

                    //2025-05-15 Added to eliminate comma error
                    // $total = (float)$total;

                    $sqlQuery =
                        'INSERT INTO ' .
                        'payslip_items ( ' .
                        'payslip_id, ' .
                        'payslip_item_type_code, ' .
                        'description, ' .
                        'accrual_date, ' .
                        'auto_calculate, ' .
                        'units, ' .
                        'rate, ' .
                        'total, ' .
                        'provident_fund_id, ' .
                        'include_in_nett_pay ' .
                        ') ' .
                        'VALUES ( ' .
                        '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10 ' .
                        ') ' .
                        'RETURNING id;';
                    $sqlResult = $db->paramQuery($sqlQuery, [
                        $payslipId,                     // payslip_id
                        $item['type']['code'],          // payslip_item_type_code
                        $item['description'],           // description
                        $accrualDate,                   // accrual_date
                        $item['autoCalculate'],         // auto_calculate
                        $item['units'],                 // units
                        $item['rate'],                  // rate
                        $total,                         // total
                        $item['providentFund']['id'],   // provident_fund_id
                        $item['includeInNettPay']       // include_in_nett_pay
                    ]);
                    if (!$sqlResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }

                    $sqlRow = $sqlResult->fetchAssociative();
                    $payslipItemId = $sqlRow['id'];

                    // Add loan payments, if any
                    if (($item['type']['code'] === '2008') && ($item['loan']['id'] !== null)) {
                        $loanCapitalPaidAdjustment = 0.00;
                        $loanNumPaymentsAdjustment = 0;

                        if (!array_key_exists('loanCapitalPaidAdjustment', $item['loan'])) {
                            $item['loan'] = [
                                'id' => $item['loan']['id'],
                                'loanCapitalPaidAdjustment' => 0.00,
                                'loanNumPaymentsAdjustment' => 0
                            ];
                        } else {
                            $loanCapitalPaidAdjustment = $item['loan']['loanCapitalPaidAdjustment'];
                            $loanNumPaymentsAdjustment = $item['loan']['loanNumPaymentsAdjustment'];
                        }

                        // Calculate the loan payment amount
                        $result = $this->calculateLoanPayment(
                            $db,
                            $item['loan']['id'],
                            $payslip['taxPeriod']['type'],
                            $payslip['toDate'],
                            $loanCapitalPaidAdjustment,
                            $loanNumPaymentsAdjustment
                        );
                        if ($result['ok'] !== true) {
                            echo (json_encode(['ok' => false, 'error' => $result['error']]));
                            return false;
                        }
                        $payment = $result['payment'];

                        $item['loan']['loanCapitalPaidAdjustment'] = $loanCapitalPaidAdjustment + $payment['capitalAmount'];
                        $item['loan']['loanNumPaymentsAdjustment'] = $loanNumPaymentsAdjustment  + 1;

                        // Add the loan payment to the table
                        $sqlQuery =
                            'INSERT INTO ' .
                            'loan_payments ( ' .
                            'loan_id, ' .
                            'interest_rate, ' .
                            'interest_amount, ' .
                            'paid_amount, ' .
                            'paid_on, ' .
                            'payslip_item_id, ' .
                            'added_by_user_id ' .
                            ') ' .
                            'VALUES ( ' .
                            '$1, $2, $3, $4, $5, $6, $7 ' .
                            ');';
                        $sqlResult = $db->paramQuery($sqlQuery, [
                            $item['loan']['id'],            // loan_id
                            $payment['interestRate'],       // interest_rate
                            $payment['interestAmount'],     // interest_amount
                            $payment['instalmentAmount'],   // paid_amount
                            $payslip['toDate'],             // paid_on
                            $payslipItemId,                 // payslip_item_id
                            null                            // added_by_user_id
                        ]);
                        if (!$sqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }
                    }
                }

                // Go to next payslip, if any
                continue;
            }

            // Try to find the specified payslip in the specified payrun
            $sqlQuery = 'SELECT id FROM payslips WHERE id = $1 AND payrun_id = $2;';
            $sqlResult = $db->paramQuery($sqlQuery, [$payslipId, $payrunId]);
            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }
            if ($sqlResult->getRowCount() != 1) {
                echo (json_encode(['ok' => false, 'error' => 'Payslip \'' . $payslipId . '\' of payrun \'' . $payrunId . '\' not found.']));
                return false;
            }

            // Was the delete key specified?
            if (array_key_exists('delete', $payslip)) {
                // Should the payslip be deleted?
                if ($payslip['delete'] === true) {
                    // Mark the specified payslip as deleted
                    $sqlQuery = 'UPDATE payslips SET status_code = \'DELE\' WHERE id = $1;';
                    $sqlResult = $db->paramQuery($sqlQuery, [$payslipId]);
                    if (!$sqlResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }

                    // Go to next payslip, if any
                    continue;
                }
            }

            // Are we activating a payslip?
            if ($payslip['statusCode'] === 'ACTI') {
                // Make certain that the pasylip period does not overlap with an existing active
                // payslip
                // ...
            }

            // Update the payslip details
            $sqlQuery =
                'UPDATE payslips SET ' .
                'payrun_id = $1, ' .
                'employee_id = $2, ' .
                'period = $3, ' .
                'sars_year = $4, ' .
                'from_date = $5, ' .
                'to_date = $6, ' .
                'status_code = $7, ' .
                'payment_period_code = $8, ' .
                'payment_period_end_day = $9, ' .
                'paye_calculation_type_code = $10, ' .
                'paye_bonus_calculation_type_code = $11, ' .
                'is_encrypted = $12 ' .
                'WHERE ' .
                'id = $13;';
            $sqlResult = $db->paramQuery($sqlQuery, [
                $payrunId,                          // payrun_id
                $payslip['employee']['id'],         // employee_id
                $payslip['taxPeriod']['number'],    // period
                $payslip['taxPeriod']['taxYear'],   // sars_year
                $payslip['fromDate'],               // from_date
                $payslip['toDate'],                 // to_date
                $payslip['statusCode'],             // status_code
                $payslip['taxPeriod']['type'],      // payment_period_code
                $payslip['employee']['paymentPeriodEndDay'], // payment_period_end_day
                $payeCalculationTypeCode,           // paye_calculation_type_code
                $payeBonusCalculationTypeCode,      // paye_bonus_calculation_type_code
                (bool)$payslip['is_encrypted'],
                $payslipId                          // id
            ]);
            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            // Were no items specified?
            if (!array_key_exists('items', $payslip)) {
                // Go to next payslip, if any
                continue;
            }

            // For every payslip item 
            foreach ($payslip['items'] as $item) {
                $itemId = $item['id'];

                // Add the item if no item id was specified
                if ($itemId == null) {
                    // Set the accrual date, if any
                    $accrualDate = null;
                    if (isset($item['accrualDate'])) {
                        $accrualDate = $item['accrualDate'];
                    }

                    // Calculate the payslip item total
                    $total = null;
                    if ($item['rate'] !== null) {
                        if ($item['units'] !== null) {
                            $total = $item['rate'] * $item['units'];
                        }
                    } else if ($item['amount'] !== null) {
                        $total = $item['amount'];
                    }

                    //2025-05-15 Added to eliminate comma error
                    // $total = (float)$total;

                    $sqlQuery =
                        'INSERT INTO ' .
                        'payslip_items ( ' .
                        'payslip_id, ' .
                        'payslip_item_type_code, ' .
                        'description, ' .
                        'accrual_date, ' .
                        'auto_calculate, ' .
                        'units, ' .
                        'rate, ' .
                        'total, ' .
                        'provident_fund_id, ' .
                        'include_in_nett_pay ' .
                        ') ' .
                        'VALUES ( ' .
                        '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10 ' .
                        ') ' .
                        'RETURNING id;';
                    $sqlResult = $db->paramQuery($sqlQuery, [
                        $payslipId,                     // payslip_id
                        $item['type']['code'],          // payslip_item_type_code
                        $item['description'],           // description
                        $accrualDate,                   // accrual_date
                        $item['autoCalculate'],         // auto_calculate
                        $item['units'],                 // units
                        $item['rate'],                  // rate
                        $total,                         // total
                        $item['providentFund']['id'],   // provident_fund_id
                        $item['includeInNettPay'],      // include_in_nett_pay
                    ]);

                    if (!$sqlResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }

                    $sqlRow = $sqlResult->fetchAssociative();
                    $itemId = $sqlRow['id'];

                    // Add loan payments, if any
                    if (($item['type']['code'] === '2008') && ($item['loan']['id'] !== null)) {
                        $loanCapitalPaidAdjustment = 0.00;
                        $loanNumPaymentsAdjustment = 0;

                        if (!array_key_exists('loanCapitalPaidAdjustment', $item['loan'])) {
                            $item['loan'] = [
                                'id' => $item['loan']['id'],
                                'loanCapitalPaidAdjustment' => 0.00,
                                'loanNumPaymentsAdjustment' => 0
                            ];
                        } else {
                            $loanCapitalPaidAdjustment = $item['loan']['loanCapitalPaidAdjustment'];
                            $loanNumPaymentsAdjustment = $item['loan']['loanNumPaymentsAdjustment'];
                        }

                        // Calculate the loan payment amount
                        $result = $this->calculateLoanPayment(
                            $db,
                            $item['loan']['id'],
                            $payslip['taxPeriod']['type'],
                            $payslip['toDate'],
                            $loanCapitalPaidAdjustment,
                            $loanNumPaymentsAdjustment
                        );
                        if ($result['ok'] !== true) {
                            echo (json_encode(['ok' => false, 'error' => $result['error']]));
                            return false;
                        }
                        $payment = $result['payment'];

                        $item['loan']['loanCapitalPaidAdjustment'] = $loanCapitalPaidAdjustment + $payment['capitalAmount'];
                        $item['loan']['loanNumPaymentsAdjustment'] = $loanNumPaymentsAdjustment  + 1;

                        // Add the loan payment to the table
                        $sqlQuery =
                            'INSERT INTO ' .
                            'loan_payments ( ' .
                            'loan_id, ' .
                            'interest_rate, ' .
                            'interest_amount, ' .
                            'paid_amount, ' .
                            'paid_on, ' .
                            'payslip_item_id, ' .
                            'added_by_user_id ' .
                            ') ' .
                            'VALUES ( ' .
                            '$1, $2, $3, $4, $5, $6, $7 ' .
                            ');';
                        $sqlResult = $db->paramQuery($sqlQuery, [
                            $item['loan']['id'],            // loan_id
                            $payment['interestRate'],       // interest_rate
                            $payment['interestAmount'],     // interest_amount
                            $payment['instalmentAmount'],   // paid_amount
                            $payslip['toDate'],             // paid_on
                            $itemId,                        // payslip_item_id
                            null                            // added_by_user_id
                        ]);
                        if (!$sqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }
                    }

                    // Go to next item, if any
                    continue;
                }

                // Try to find the specified item in the specified payslip
                $sqlQuery = 'SELECT id FROM payslip_items WHERE id = $1 AND payslip_id = $2;';
                $sqlResult = $db->paramQuery($sqlQuery, [$itemId, $payslipId]);
                if (!$sqlResult->isValid()) {
                    echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                    return false;
                }
                if ($sqlResult->getRowCount() != 1) {
                    echo (json_encode(['ok' => false, 'error' => 'Payslip item \'' . $itemId . '\' of payslip \'' . $payslipId . '\' not found.']));
                    return false;
                }

                // Was the delete key specified?
                if (array_key_exists('delete', $item)) {
                    // Should the item be deleted?
                    if ($item['delete'] === true) {
                        // Delete loan payments, if any
                        $sqlQuery = 'DELETE FROM loan_payments WHERE payslip_item_id = $1;';
                        $sqlResult = $db->paramQuery($sqlQuery, [$itemId]);
                        if (!$sqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }

                        // Delete the payslip item
                        $sqlQuery = 'DELETE FROM payslip_items WHERE id = $1;';
                        $sqlResult = $db->paramQuery($sqlQuery, [$itemId]);
                        if (!$sqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }

                        // Go to next item, if any
                        continue;
                    }
                }

                // Update the specified payslip item

                // Set the accrual date, if any
                $accrualDate = null;
                if (isset($item['accrualDate'])) {
                    $accrualDate = $item['accrualDate'];
                }

                // Calculate the payslip item total
                $total = null;
                if ($item['rate'] !== null) {
                    if ($item['units'] !== null) {
                        $total = $item['rate'] * $item['units'];
                    }
                } else if ($item['amount'] !== null) {
                    $total = $item['amount'];
                }

                //2025-05-15 Added to eliminate comma error
                // $total = (float)$total;

                $sqlQuery =
                    'UPDATE ' .
                    'payslip_items ' .
                    'SET ' .
                    'payslip_id = $2, ' .
                    'payslip_item_type_code = $3, ' .
                    'description = $4, ' .
                    'accrual_date = $5, ' .
                    'auto_calculate = $6, ' .
                    'units = $7, ' .
                    'rate = $8, ' .
                    'total = $9, ' .
                    'include_in_nett_pay = $10 ' .
                    'WHERE ' .
                    'id = $1;';
                $sqlResult = $db->paramQuery($sqlQuery, [
                    $itemId,                  // id
                    $payslipId,               // payslip_id
                    $item['type']['code'],    // payslip_item_type_code
                    $item['description'],     // description
                    $accrualDate,             // accrual_date
                    $item['autoCalculate'],   // auto_calculate
                    $item['units'],           // units
                    $item['rate'],            // rate
                    $total,                   // total
                    $item['includeInNettPay'] // auto_calculate
                ]);

                if (!$sqlResult->isValid()) {
                    echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                    return false;
                }

                // Update loan payments, if any
                if (($item['type']['code'] === '2008') && ($item['loan']['id'] !== null)) {
                    $loanCapitalPaidAdjustment = 0.00;
                    $loanNumPaymentsAdjustment = 0;

                    if (!array_key_exists('loanCapitalPaidAdjustment', $item['loan'])) {
                        $item['loan'] = [
                            'id' => $item['loan']['id'],
                            'loanCapitalPaidAdjustment' => 0.00,
                            'loanNumPaymentsAdjustment' => 0
                        ];
                    } else {
                        $loanCapitalPaidAdjustment = $item['loan']['loanCapitalPaidAdjustment'];
                        $loanNumPaymentsAdjustment = $item['loan']['loanNumPaymentsAdjustment'];
                    }

                    // Calculate the loan payment amount
                    $result = $this->calculateLoanPayment(
                        $db,
                        $item['loan']['id'],
                        $payslip['taxPeriod']['type'],
                        $payslip['toDate'],
                        $loanCapitalPaidAdjustment,
                        $loanNumPaymentsAdjustment
                    );
                    if ($result['ok'] !== true) {
                        echo (json_encode(['ok' => false, 'error' => $result['error']]));
                        return false;
                    }
                    $payment = $result['payment'];

                    $item['loan']['loanCapitalPaidAdjustment'] = $loanCapitalPaidAdjustment + $payment['capitalAmount'];
                    $item['loan']['loanNumPaymentsAdjustment'] = $loanNumPaymentsAdjustment  + 1;

                    // Add the loan payment to the table
                    $sqlQuery =
                        'UPDATE ' .
                        'loan_payments ' .
                        'SET ' .
                        'interest_rate = $1, ' .
                        'interest_amount = $2, ' .
                        'paid_amount = $3, ' .
                        'paid_on = $4, ' .
                        'added_by_user_id = $5 ' .
                        'WHERE ' .
                        'loan_id = $6 AND ' .
                        'payslip_item_id = $7;';
                    $sqlResult = $db->paramQuery($sqlQuery, [
                        $payment['interestRate'],       // interest_rate
                        $payment['interestAmount'],     // interest_amount
                        $payment['instalmentAmount'],   // paid_amount
                        $payslip['toDate'],             // paid_on
                        null,                           // added_by_user_id
                        $item['loan']['id'],            // loan_id
                        $itemId                         // payslip_item_id
                    ]);
                    if (!$sqlResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }
                }
            }
        }

        // Commit the sql transaction
        $db->commitTransaction();

        // Send result
        echo (json_encode([
            'ok' => true
        ]));

        return true;
    }

    // Function to remove the specified payrun
    //
    // Required Parameters
    //  payrunId        The id of the payrun to delete
    //
    // Optional Parameters
    //  None
    public function remove($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];

        // Start SQL transaction
        $db->startTransaction();

        // Lock the relevant table(s)
        $db->query('LOCK TABLE accounting_export_history IN EXCLUSIVE MODE;');
        $db->query('LOCK TABLE accounting_export_transaction_history IN EXCLUSIVE MODE;');
        $db->query('LOCK TABLE loan_payments IN EXCLUSIVE MODE;');
        $db->query('LOCK TABLE payruns IN EXCLUSIVE MODE;');
        $db->query('LOCK TABLE payslip_items IN EXCLUSIVE MODE;');
        $db->query('LOCK TABLE payslips IN EXCLUSIVE MODE;');
        $db->query('LOCK TABLE uif_electronic_declartion_history IN EXCLUSIVE MODE;');

        // Check if the specified payrun already been processed.
        $sqlQuery = 'SELECT processed_on FROM payruns WHERE id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() != 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        if ($sqlRow['processed_on'] !== null) {
            echo (json_encode(['ok' => false, 'error' => 'The payrun cannot be removed because it has already been processed.']));
            return false;
        }

        // Delete the accounting export history
        $sqlQuery = 'DELETE FROM accounting_export_transaction_history WHERE accounting_export_history_id IN( ' .
            'SELECT id FROM accounting_export_history WHERE payrun_id = $1 ' .
            ');';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Delete the accounting export history
        $sqlQuery = 'DELETE FROM accounting_export_history WHERE payrun_id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Remove reference to the payrun form uif declarations
        $sqlQuery = 'UPDATE uif_electronic_declartion_history SET payrun_id = NULL WHERE payrun_id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Delete the loan payments
        $sqlQuery = 'DELETE FROM loan_payments WHERE payslip_item_id IN( SELECT id FROM payslip_items WHERE payslip_id IN( SELECT id FROM payslips WHERE payrun_id = $1 ) );';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Delete the payrun payslip items
        $sqlQuery = 'DELETE FROM payslip_items WHERE payslip_id IN( SELECT id FROM payslips WHERE payrun_id = $1 );';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Delete the payrun payslips
        $sqlQuery = 'DELETE FROM payslips WHERE payrun_id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Delete the specified payrun
        $sqlQuery = 'DELETE FROM payruns WHERE id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Commit SQL transaction
        $db->commitTransaction();

        echo (json_encode(['ok' => true]));
        return true;
    }

    // Function to process the specified payrun
    //
    // Required Parameters
    //  payrunId        The id of the payrun to process
    //
    // Optional Parameters
    //  None
    public function process($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
            'emailPayslips' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false],
            'encryptPayslips' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];
        $emailPayslips = $data['emailPayslips'];
        $encryptPayslips = $data['encryptPayslips'];

        // Check if the specified payrun already been processed.
        $sqlQuery = 'SELECT processed_on FROM payruns WHERE id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() != 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        if ($sqlRow['processed_on'] !== null) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' has already been processed.']));
            return false;
        }

        // Start transaction
        $db->startTransaction();

        // Lock the relevant tables
        $db->paramQuery('LOCK TABLE loans IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payruns IN ACCESS EXCLUSIVE MODE', []);

        // Get all the payslips for the payrun to do sanity checks 
        $sqlQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.period, ' .
            'payslips.sars_year, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.status_code, ' .
            'payslips.payment_period_code, ' .
            'payslips.payment_period_end_day, ' .
            'payslips.paye_bonus_calculation_type_code, ' .
            'payslips.employee_id, ' .
            'employees.alias AS employee_name ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'WHERE ' .
            'payslips.payrun_id = $1 AND ' .
            'payslips.status_code = \'ACTI\' ' .
            'ORDER BY ' .
            'payslips.employee_id ASC, payslips.id ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $payrunId
        ]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        $payslips = [];
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            $payslips[] = [
                'id' => $sqlRow['id'],
                'employee' => [
                    'id' => $sqlRow['employee_id'],
                    'name' => $sqlRow['employee_name']
                ],
                'taxPeriod' => [
                    'type' => $sqlRow['payment_period_code'],
                    'number' => $sqlRow['period'],
                    'taxYear' => $sqlRow['sars_year']
                ],
                'payeBonusCalculationTypeCode' => $sqlRow['paye_bonus_calculation_type_code'],
                'fromDate' => $sqlRow['from_date'],
                'toDate' => $sqlRow['to_date']
            ];
        }

        // Are there no payslips
        if (count($payslips) <= 0) {
            echo (json_encode(['ok' => false, 'error' => 'The payrun cannot be processed because there are no payslips in the payrun.']));
            return false;
        }

        // For every payslip in the payrun
        for ($i = 0; $i < count($payslips); $i++) {
            // Check that the payslip isn't in conflict with any payslips from other payruns
            $sqlQuery =
                'SELECT DISTINCT ' .
                'payslips.id ' .
                'FROM ' .
                'payslips ' .
                'LEFT JOIN ' .
                'payruns ON payruns.id = payslips.payrun_id ' .
                'WHERE ' .
                'payruns.processed_on IS NOT NULL AND ' .
                'payslips.payrun_id != $1 AND ' .
                'payslips.employee_id = $2 AND ' .
                'payslips.status_code = \'ACTI\' AND ' .
                '( ' .
                '( ' .
                'payslips.sars_year = $3 AND ' .
                'payslips.payment_period_code = $4 AND ' .
                'payslips.period = $5 ' .
                ') OR ' .
                '( ' .
                '( ' .
                'payslips.from_date >= $6 AND ' .
                'payslips.from_date <= $7 ' .
                ') OR ' .
                '( ' .
                'payslips.to_date >= $6 AND ' .
                'payslips.to_date <= $7 ' .
                ') ' .
                ') ' .
                ');';
            $sqlResult = $db->paramQuery($sqlQuery, [
                $payrunId,
                $payslips[$i]['employee']['id'],
                $payslips[$i]['taxPeriod']['taxYear'],
                $payslips[$i]['taxPeriod']['type'],
                $payslips[$i]['taxPeriod']['number'],
                $payslips[$i]['fromDate'],
                $payslips[$i]['toDate']
            ]);
            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            // If we have a row then that payslip is in conflict
            if ($sqlResult->getRowCount() >= 1) {
                echo (json_encode(['ok' => false, 'error' => 'The payrun cannot be processed because the payslip for \'' . $payslips[$i]['employee']['name'] . '\' for the period \'' . $payslips[$i]['fromDate'] . ' to ' . $payslips[$i]['toDate'] . '\' is in conflict with one or more payslips from another payrun.']));
                return false;
            }

            // For every other payslip in the payrun
            for ($j = 0; $j < count($payslips); $j++) {
                // Don't check the same payslip
                if ($i == $j) continue;

                // Is the payslip for the same employee?
                if ($payslips[$i]['employee']['id'] == $payslips[$j]['employee']['id']) {
                    // Is the payslip for the same tax period and year?
                    if (($payslips[$i]['taxPeriod']['type'] ==  $payslips[$j]['taxPeriod']['type']) &&
                        ($payslips[$i]['taxPeriod']['taxYear'] ==  $payslips[$j]['taxPeriod']['taxYear']) &&
                        ($payslips[$i]['taxPeriod']['number'] == $payslips[$j]['taxPeriod']['number'])
                    ) {
                        echo (json_encode(['ok' => false, 'error' => 'The payrun cannot be processed because the payslip for \'' . $payslips[$i]['employee']['name'] . '\' for the period \'' . $payslips[$i]['fromDate'] . ' to ' . $payslips[$i]['toDate'] . '\' has for the same tax year and period as one or more other payslips in the payrun.']));
                        return false;
                    }
                    // Does the payslip overlap with the period of another payslip?
                    else if ((($payslips[$i]['fromDate'] >= $payslips[$j]['fromDate']) &&
                            ($payslips[$i]['fromDate'] <= $payslips[$j]['toDate'])
                        ) ||
                        (($payslips[$i]['toDate'] >= $payslips[$j]['fromDate']) &&
                            ($payslips[$i]['toDate'] <= $payslips[$j]['toDate'])
                        )
                    ) {
                        echo (json_encode(['ok' => false, 'error' => 'The payrun cannot be processed because the payslip for \'' . $payslips[$i]['employee']['name'] . '\' for the period \'' . $payslips[$i]['fromDate'] . ' to ' . $payslips[$i]['toDate'] . '\' has an overlapping period with one or more other payslips in the payrun.']));
                        return false;
                    }
                }
            }

            // Get the loan details of every loan, if any
            $sqlLoanQuery =
                'SELECT ' .
                'loans.id, ' .
                'loans.description, ' .
                'loans.loan_status_type_code, ' .
                'loans.loan_interest_type_code, ' .
                'loans.principal_amount, ' .
                'loans.adjust_loan_amount, ' .
                'loans.start_date ' .
                'FROM ' .
                'loans ' .
                'LEFT JOIN ' .
                'loan_payments ON loan_payments.loan_id = loans.id ' .
                'LEFT JOIN ' .
                'payslip_items ON payslip_items.id = loan_payments.payslip_item_id ' .
                'LEFT JOIN ' .
                'payslips ON payslips.id = payslip_items.payslip_id ' .
                'WHERE ' .
                'payslips.id = $1;';
            $sqlLoanResult = $db->paramQuery($sqlLoanQuery, [
                $payslips[$i]['id']
            ]);
            if (!$sqlLoanResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            // For every loan on the payslip
            while ($sqlLoanRow = $sqlLoanResult->fetchAssociative()) {
                // Get the loan history
                $sqlLoanHistoryQuery =
                    'SELECT ' .
                    'loan_history.total_payments, ' .
                    'loan_history.interest_rate, ' .
                    'loan_history.loan_capitalization_period_type_code, ' .
                    'loan_history.capitalization_day ' .
                    'FROM ' .
                    'loan_history ' .
                    'WHERE ' .
                    'loan_history.loan_id = $1 ' .
                    'ORDER BY ' .
                    'loan_history.added_on DESC, loan_history.id DESC ' .
                    'LIMIT 1;';
                $sqlLoanHistoryResult = $db->paramQuery($sqlLoanHistoryQuery, [$sqlLoanRow['id']]);
                if (!$sqlLoanHistoryResult->isValid()) {
                    return ['ok' => false, 'error' => 'Database error.'];
                }
                $sqlLoanHistoryRow = $sqlLoanHistoryResult->fetchAssociative();

                // Get the loan payments for all processed payruns as well as the current payrun and any manual payments
                $outstandingAmount = $sqlLoanRow['principal_amount'];
                $outstandingPayments = $sqlLoanHistoryRow['total_payments'];
                $sqlLoanPaymentsQuery =
                    'SELECT ' .
                    'COUNT(CASE WHEN loan_payments.payslip_item_id IS NOT NULL THEN loan_payments.id ELSE NULL END) AS num_payments, ' .
                    'SUM(loan_payments.interest_amount) AS total_interest, ' .
                    'SUM(loan_payments.paid_amount) AS total_paid, ' .
                    'MAX(loan_payments.paid_on) AS last_payment_date ' .
                    'FROM ' .
                    'loan_payments ' .
                    'LEFT JOIN ' .
                    'payslip_items ON payslip_items.id = loan_payments.payslip_item_id ' .
                    'LEFT JOIN ' .
                    'payslips ON payslips.id = payslip_items.payslip_id ' .
                    'LEFT JOIN ' .
                    'payruns ON payruns.id = payslips.payrun_id ' .
                    'WHERE ' .
                    '(payruns.processed_on IS NOT NULL OR payruns.id = $1 OR loan_payments.payslip_item_id IS NULL) AND ' .
                    'loan_payments.loan_id = $2;';
                $sqlLoanPaymentsResult = $db->paramQuery($sqlLoanPaymentsQuery, [
                    $payrunId,          // payruns.id
                    $sqlLoanRow['id']   // loan_id
                ]);
                if (!$sqlLoanPaymentsResult->isValid()) {
                    return ['ok' => false, 'error' => 'Database error.'];
                }

                // Are there any payments on the loan?
                if ($sqlLoanPaymentsResult->getRowCount() > 0) {
                    // Re-calculate the oustanding loan amount and number of payments
                    $sqlLoanPaymentsRow = $sqlLoanPaymentsResult->fetchAssociative();
                    $outstandingAmount = $outstandingAmount - ($sqlLoanPaymentsRow['total_paid'] - $sqlLoanPaymentsRow['total_interest']);
                    $outstandingPayments = $outstandingPayments - $sqlLoanPaymentsRow['num_payments'];
                }

                // Are there NO payments left or has the loan been paid in full?
                if (($outstandingPayments <= 0) || ($outstandingAmount < 0.01)) {
                    // Mark the specified loan as fully paid
                    $sqlQuery = 'UPDATE loans SET loan_status_type_code = \'PAID\', fully_paid_on = $1 WHERE id = $2;';
                    $sqlResult = $db->paramQuery($sqlQuery, [
                        date('Y-m-d', time()),  // fully_paid_on
                        $sqlLoanRow['id']       // id
                    ]);
                    if (!$sqlResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }
                }
            }
        }

        // Mark the specified payrun as processed
        $sqlQuery = 'UPDATE payruns SET processed_on = $1 WHERE id = $2;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            date('Y-m-d', time()),  // processed_on
            $payrunId               // id
        ]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Commit the sql transaction
        $db->commitTransaction();


        //
        // PROCESS PAYSLIP LEAVE
        //

        // Get details about every active payslip
        $payslipQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.employee_id ' .
            'FROM ' .
            'payslips ' .
            'WHERE ' .
            'payslips.payrun_id = $1 AND ' .
            'payslips.status_code = \'ACTI\' ' .
            'ORDER BY payslips.employee_id ASC;';
        $payslipResult = $db->paramQuery($payslipQuery, [
            $payrunId
        ]);
        if (!$payslipResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Calculate leave and email the payslip to the employees where possible
        while ($payslipRow = $payslipResult->fetchAssociative()) {
            // Set time limit to 10 minutes
            set_time_limit(600);

            // Get all the items for the specified payslip
            $itemQuery =
                'SELECT DISTINCT ' .
                'payslip_items.id, ' .
                'payslip_items.payslip_item_type_code, ' .
                'payslip_item_types.name AS type_name, ' .
                'payslip_item_types.payslip_item_unit_code, ' .
                'payslip_item_types.payslip_category_code, ' .
                'payslip_categories.name AS payslip_category_name, ' .
                'payslip_items.description, ' .
                'payslip_items.accrual_date, ' .
                'payslip_items.units, ' .
                'payslip_items.rate, ' .
                'payslip_items.total ' .
                'FROM ' .
                'payslip_items ' .
                'LEFT JOIN ' .
                'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
                'LEFT JOIN ' .
                'payslip_categories ON payslip_categories.code = payslip_item_types.payslip_category_code ' .
                'WHERE ' .
                'payslip_items.payslip_id = $1 ' .
                'ORDER BY ' .
                'payslip_categories.name DESC;';
            $itemResult = $db->paramQuery($itemQuery, [
                $payslipRow['id']
            ]);
            if (!$itemResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            // Set the payslip item details
            $hoursWorked = 0.00;
            $daysWorked = null;
            while ($itemRow = $itemResult->fetchAssociative()) {
                // Add all hourly Income items, including Hourly Wage and Overtime for leave calculations.
                if ($itemRow['payslip_category_code'] === 'INCO' && $itemRow['payslip_item_unit_code'] === 'PHOU') {
                    $hoursWorked += (float)$itemRow['units'] ?? 0;
                } else if ($itemRow['payslip_item_unit_code'] === 'PDAY') {
                    $daysWorked = $itemRow['units'];
                }

                // Calculate the amount
                $amount = $itemRow['total'];
                if ($itemRow['units'] !== null && $itemRow['rate'] !== null) {
                    $amount = doubleval($itemRow['units']) * doubleval($itemRow['rate']);
                }
            }

            // Set employee details for calculating leave
            $leaveDetails = [
                'employeeId' => $payslipRow['employee_id'],
                'payslipId' => $payslipRow['id'],
                'payrunId' => $payrunId,
                'hoursWorked' => $hoursWorked,
                'daysWorked' => $daysWorked,
                'leaveSourceType' => 'PAYS',
                'leaveDate' => $payslipRow['to_date'],
                'payslipStartDate' => $payslipRow['from_date'],
            ];

            // Calculate employee leave
            $leaveResult = \LeaveUtil\processEmployeeLeave($leaveDetails, $user, $db);
        }


        //
        // PRINT, ENCRYPT AND EMAIL THE PAYSLIPS
        //

        // Use the mailer module to send payslips
        System::useModule('phpmailer');

        // Load the payslip template
        System::includeFile('payslip_printing/PayslipPrinterDefault.php');

        // Create a new payslip printer
        $printer = new PayslipPrinter([]);

        // Get details about every active payslip ecryption status
        $payslipEcryptionQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.employee_id, ' .
            'payslips.is_encrypted, ' .
            'employees.id AS employee_id, ' .
            'employees.full_names, ' .
            'employees.first_name, ' .
            'employees.last_name, ' .
            'employees.id_number, ' .
            'employees.passport_number ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'WHERE ' .
            'payslips.payrun_id = $1 AND ' .
            'payslips.status_code = \'ACTI\' ' .
            'ORDER BY employees.id ASC;';
        $payslipEncryptionResult = $db->paramQuery($payslipEcryptionQuery, [
            $payrunId
        ]);
        if (!$payslipEncryptionResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Calculate leave and email the payslip to the employees where possible
        while ($PERow = $payslipEncryptionResult->fetchAssociative()) {
            // Debugging
            // error_log('Encrypt flag in process(): ' . ($encryptPayslips ? 'true' : 'false'));

            // Enable encryption if selected for payrun or individual payslips
            $shouldEncrypt = $encryptPayslips === true || (bool)$PERow['is_encrypted'] === true;

            if ($shouldEncrypt) {

                // If employee doesn't have a valid ID or passport number, encryption should be blocked - processing of payrun continues.
                $identityNumber = $PERow['id_number'] ?: $PERow['passport_number'];

                if (empty($identityNumber)) {

                    // Log employees where encryption is skipped
                    //error_log('Encryption skipped. Missing identity for employee ' . $PERow['full_names']);

                    // Track warnings
                    $encryptionWarnings[] = $PERow['full_names'];

                    // Ensure db is_encrypted is false
                    $db->paramQuery(
                        'UPDATE payslips SET is_encrypted = false WHERE id = $1;',
                        [$PERow['id']]
                    );
                } else {

                    // db is_encrypted updated to true
                    $db->paramQuery(
                        'UPDATE payslips SET is_encrypted = true WHERE id = $1;',
                        [$PERow['id']]
                    );

                    // Encrypt PDF
                    //$printer->enableEncryption($identityNumber);
                }
            }
        }

        if ($emailPayslips) {

            $templateConfig = $printer->getConfigParameters();

            $sqlQuery = 'SELECT value FROM config WHERE name = \'client_data_dir\'';
            $sqlResult = $db->paramQuery($sqlQuery, []);
            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }
            $sqlRow = $sqlResult->fetchAssociative();

            // Create payslip template image directory
            $imageDir = CONF_CLIENT_DIR . $sqlRow['value'] . '/payslip_images/';

            // Get saved config details
            $sqlQuery =
                'SELECT ' .
                'payslip_templates.id, payslip_template_config.name, payslip_template_config.value ' .
                'FROM ' .
                'payslip_templates ' .
                'LEFT JOIN ' .
                'payslip_template_config ON payslip_template_id = payslip_templates.id ' .
                'WHERE ' .
                'payslip_templates.name = \'default\'';
            $sqlResult = $db->paramQuery($sqlQuery, []);
            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            $config = [];

            // Create config array
            while ($sqlRow = $sqlResult->fetchAssociative()) {

                // if to handle 'name' === null or empty string exceptions
                if ($sqlRow['name'] === null || $sqlRow['name'] === '') {
                    error_log(
                        'Payrun config row with NULL/empty name: ' .
                            json_encode($sqlRow)
                    );
                    continue;
                }
                $skip = false;
                for ($i = 0; $i < count($templateConfig); $i++) {
                    if ($sqlRow['name'] === $templateConfig[$i]['name']) {
                        if ($templateConfig[$i]['type'] === 'image') {
                            if (file_exists($imageDir . $sqlRow['value'] . '.png')) {
                                $config[$sqlRow['name']] = $imageDir . $sqlRow['value'] . '.png';
                            }
                            $skip = true;
                            break;
                        }
                    }
                }
                if (!$skip) {
                    $config[$sqlRow['name']] = $sqlRow['value'];
                }
            }

            // Create a random folder in the temp directory
            $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
            $charactersLength = strlen($characters);

            $destDir = '';
            for ($i = 0; $i < 32; $i++) {
                $destDir = $destDir . $characters[rand(0, $charactersLength - 1)];
            }
            $destDir = CONF_TEMP_DIR . $destDir . '/';

            // Does the destination folder not exist?
            if (!file_exists($destDir)) {
                mkdir($destDir, 0777, true);
            }

            // Get the company details required to print payslips
            $sqlQuery =
                'SELECT ' .
                'company_details.id, ' .
                'company_details.name, ' .
                'company_details.alias, ' .
                'company_details.registration_number, ' .
                'company_details.physical_address_unit, ' .
                'company_details.physical_address_complex, ' .
                'company_details.physical_address_street, ' .
                'company_details.physical_address_suburb, ' .
                'company_details.physical_address_city, ' .
                'company_details.physical_address_postal_code, ' .
                'company_details.physical_address_country_code, ' .
                'company_details.postal_address_line_1, ' .
                'company_details.postal_address_line_2, ' .
                'company_details.postal_address_line_3, ' .
                'company_details.postal_address_code, ' .
                'company_details.tel_number, ' .
                'company_details.fax_number, ' .
                'company_details.email_address, ' .
                'company_details.paye_reference_number, ' .
                'company_details.sdl_payment_reference_number, ' .
                'company_details.uif_payment_reference_number, ' .
                'company_details.uif_registration_number, ' .
                'company_details.sic_code, ' .
                'company_details.eti_status_code, ' .
                'company_details.special_economic_zone_code, ' .
                'company_details.diplomatic_indemnity, ' .
                'company_details.sars_contact_email_address, ' .
                'company_details.uif_contact_person, ' .
                'company_details.uif_contact_email_address, ' .
                'company_details.uif_contact_number, ' .
                'countries.name AS physical_address_country_name ' .
                'FROM ' .
                'company_details ' .
                'LEFT JOIN ' .
                'countries ON countries.code = company_details.physical_address_country_code ' .
                'ORDER BY id DESC LIMIT 1; ';

            $sqlResult = $db->paramQuery($sqlQuery, []);
            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            $sqlRow = $sqlResult->fetchAssociative();

            $companyName = $sqlRow['name'];
            $companyAddressLine1 = $sqlRow['postal_address_line_1'];
            $companyAddressLine2 = $sqlRow['postal_address_line_2'];
            $companyAddressLine3 = $sqlRow['postal_address_line_3'];
            $companyAddressLine4 = $sqlRow['postal_address_code'];
            $companyTel = $sqlRow['tel_number'];
            $companyFax = $sqlRow['fax_number'];
            $companyEmail = $sqlRow['email_address'];
            $companyLogo = '';

            // Get details about every active payslip
            $payslipQuery =
                'SELECT DISTINCT ' .
                'payslips.id, ' .
                'payslips.period, ' .
                'payslips.sars_year, ' .
                'payslips.from_date, ' .
                'payslips.to_date, ' .
                'payslips.employee_id, ' .
                'payslips.is_encrypted, ' .
                'employees.id AS employee_id, ' .
                'employees.full_names, ' .
                'employees.first_name, ' .
                'employees.last_name, ' .
                'employees.alias, ' .
                'employees.id_number, ' .
                'employees.passport_number, ' .
                'employees.income_tax_number, ' .
                'employees.cell_number, ' .
                'employees.email_address, ' .
                'employees.payment_period_code, ' .
                'employees.payment_period_end_day, ' .
                'departments.name AS department_name, ' .
                'employees.employment_position, ' .
                'employees.employment_start_date, ' .
                'employees.employment_end_date, ' .
                'employees.postal_address_line_1, ' .
                'employees.postal_address_line_2, ' .
                'employees.postal_address_line_3, ' .
                'employees.postal_address_code, ' .
                'employees.code, ' .
                'employees.send_payslip_by_email, ' .
                'employee_bank_details.account_number, ' .
                'employee_bank_details.branch_code, ' .
                'bank_account_types.name AS bank_account_type, ' .
                'financial_institutions.name AS financial_institution_name ' .
                'FROM ' .
                'payslips ' .
                'LEFT JOIN ' .
                'employees ON employees.id = payslips.employee_id ' .
                'LEFT JOIN ' .
                'departments ON departments.id = employees.department_id ' .
                'LEFT JOIN ' .
                'employee_bank_details ON employee_bank_details.employee_id = employees.id ' .
                'LEFT JOIN ' .
                'bank_account_types ON employee_bank_details.bank_account_type_code = bank_account_types.code ' .
                'LEFT JOIN ' .
                'financial_institutions ON employee_bank_details.financial_institution_code = financial_institutions.code ' .
                'WHERE ' .
                'payslips.payrun_id = $1 AND ' .
                'payslips.status_code = \'ACTI\' ' .
                'ORDER BY employees.id ASC;';
            $payslipResult = $db->paramQuery($payslipQuery, [
                $payrunId
            ]);
            if (!$payslipResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            // Calculate leave and email the payslip to the employees where possible
            while ($payslipRow = $payslipResult->fetchAssociative()) {
                // Set time limit to 10 minutes
                set_time_limit(600);

                // Clear previous payslip printer details, if any
                $printer->clear();

                // Set encryption for this employee's payslip only (must be set per-iteration,
                // since $printer is a single shared object reused across employees)
                $identityNumber = $payslipRow['id_number'] ?: $payslipRow['passport_number'];
                $shouldEncrypt = $encryptPayslips === true || (bool)$payslipRow['is_encrypted'] === true;

                if ($shouldEncrypt && !empty($identityNumber)) {
                    $printer->enableEncryption($identityNumber);
                } else {
                    $printer->disableEncryption();
                }

                // Set config of the pdf
                $printer->setConfig($config);

                // Add the company, employee, and payslip details to the payslip printer
                $printer->setCompanyName($companyName);
                $printer->setCompanyAddress($companyAddressLine1, $companyAddressLine2, $companyAddressLine3, $companyAddressLine4);
                $printer->setCompanyTel($companyTel);
                $printer->setCompanyFaxNumber($companyFax);
                $printer->setCompanyEmail($companyEmail);
                $printer->setCompanyLogo($companyLogo);

                $department = $payslipRow['department_name'];
                if ($department === null) $department = '';

                $printer->setEmployeeFullName($payslipRow['full_names'] . ' ' . $payslipRow['last_name']);
                $printer->setEmployeeAlias($payslipRow['alias']);
                $printer->setEmployeeCode($payslipRow['code']);
                $printer->setEmployeeDepartment($department);
                $printer->setEmployeePosition($payslipRow['employment_position']);
                $printer->setEmployeeEmploymentStart($payslipRow['employment_start_date']);
                $printer->setEmployeeEmail($payslipRow['email_address']);
                $printer->setEmployeeAddress($payslipRow['postal_address_line_1'], $payslipRow['postal_address_line_2'], $payslipRow['postal_address_line_3'], $payslipRow['postal_address_code']);
                $printer->setEmployeeCell($payslipRow['cell_number']);
                $printer->setEmployeeIdNumber($payslipRow['id_number']);
                $printer->setEmployeePassportNumber($payslipRow['passport_number']);
                $printer->setEmployeeIncomeTaxNumber($payslipRow['income_tax_number']);

                $bankAccountType = $payslipRow['bank_account_type'];
                if ($bankAccountType === null) $bankAccountType = '';
                $printer->setEmployeeBankType($bankAccountType);

                $financialInstitutionName = $payslipRow['financial_institution_name'];
                if ($financialInstitutionName === null) $financialInstitutionName = '';
                $printer->setEmployeeBankName($financialInstitutionName);

                $accountNumber = $payslipRow['account_number'];
                if ($accountNumber === null) $accountNumber = '';
                $printer->setEmployeeAccountNumber($accountNumber);

                $branchCode = $payslipRow['branch_code'];
                if ($branchCode === null) $branchCode = '';
                $printer->setEmployeeBankCode($branchCode);

                $printer->setEmployeePeriod($payslipRow['from_date'] . ' - ' . $payslipRow['to_date']);
                $printer->setPayslipToDate($payslipRow['to_date']);

                // Get all the items for the specified payslip
                $itemQuery =
                    'SELECT DISTINCT ' .
                    'payslip_items.id, ' .
                    'payslip_items.payslip_item_type_code, ' .
                    'payslip_item_types.name AS type_name, ' .
                    'payslip_item_types.payslip_item_unit_code, ' .
                    'payslip_item_types.payslip_category_code, ' .
                    'payslip_categories.name AS payslip_category_name, ' .
                    'payslip_items.description, ' .
                    'payslip_items.accrual_date, ' .
                    'payslip_items.units, ' .
                    'payslip_items.rate, ' .
                    'payslip_items.total, ' .
                    'payslip_items.include_in_nett_pay ' .
                    'FROM ' .
                    'payslip_items ' .
                    'LEFT JOIN ' .
                    'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
                    'LEFT JOIN ' .
                    'payslip_categories ON payslip_categories.code = payslip_item_types.payslip_category_code ' .
                    'WHERE ' .
                    'payslip_items.payslip_id = $1 ' .
                    'ORDER BY ' .
                    'payslip_categories.name DESC;';
                $itemResult = $db->paramQuery($itemQuery, [
                    $payslipRow['id']
                ]);
                if (!$itemResult->isValid()) {
                    echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                    return false;
                }

                // Set the payslip item details
                $hoursWorked = null;
                $daysWorked = null;
                while ($itemRow = $itemResult->fetchAssociative()) {
                    // Remember hours or days worked, if any
                    if ($itemRow['payslip_item_unit_code'] === 'PHOU') {
                        $hoursWorked = $itemRow['units'];
                    } else if ($itemRow['payslip_item_unit_code'] === 'PDAY') {
                        $daysWorked = $itemRow['units'];
                    }

                    // Calculate the amount
                    $amount = $itemRow['total'];
                    if ($itemRow['units'] !== null && $itemRow['rate'] !== null) {
                        $amount = doubleval($itemRow['units']) * doubleval($itemRow['rate']);
                    }

                    // Set the description
                    $description = $itemRow['description'];

                    // Is it an overtime item?
                    if ($itemRow['payslip_item_type_code'] == '1005' || $itemRow['payslip_item_type_code'] == '5008' || $itemRow['payslip_item_type_code'] == '5009') {
                        // Add the number of hours worked to the payslip item description
                        $description = $description . ' (' . $hoursWorked . ' hours @ ' . $itemRow['rate'] . ' per hour)';
                    }

                    // Add hours worked and hourly rate to description
                    if ($itemRow['payslip_item_type_code'] == '1001') {
                        $description = $description . ' (' . $hoursWorked . ' hours @ ' . $itemRow['rate'] . ' per hour)';
                    }

                    // Add days worked and daily rate to description
                    if ($itemRow['payslip_item_type_code'] == '1002') {
                        $description = $description . ' (' . $daysWorked . ' days @ ' . $itemRow['rate'] . ' per day)';
                    }

                    // Add the specified item details to the payslip printer
                    $printer->addPayslipItem($itemRow['payslip_category_name'], $description, $amount, $itemRow['include_in_nett_pay']);
                }

                // $leaveData = \LeaveUtil\getLeaveBalances( $payslipRow['employee_id'], $payslipRow['from_date'], $payslipRow['to_date'], $user, $db );
                $leaveData = \LeaveUtil\calculateLeaveBalances($payslipRow['employee_id'], $payslipRow['from_date'], $payslipRow['to_date'], $user, $db);

                foreach ($leaveData as $key => $value) {
                    $printer->addLeaveItem(
                        $key,
                        $leaveData[$key]['adjustment'],
                        $leaveData[$key]['accrued'],
                        $leaveData[$key]['taken'],
                        $leaveData[$key]['balance'],
                        $leaveData[$key]['unit']
                    );
                }

                // Print the payslip
                $printer->printPayslip();

                // Create a random filename for the payslip
                $filename = '';
                for ($i = 0; $i < 32; $i++) {
                    $filename = $filename . $characters[rand(0, $charactersLength - 1)];
                }
                $filename = $destDir . $filename . '.pdf';

                // Save the file
                $printer->saveToFile($filename);

                // Skip employees that have payslip emails disabled.
                if ($payslipRow['send_payslip_by_email'] !== true) {
                    if (file_exists($filename)) {
                        unlink($filename);
                    }
                    continue;
                }

                // Does the specified employee not have a valid email address?
                if ($payslipRow['email_address'] === null || $payslipRow['email_address'] === '') {
                    if (file_exists($filename)) {
                        unlink($filename);
                    }
                    // Go to the next payslip
                    continue;
                }

                // Send the email
                $mail = new PHPMailer\PHPMailer\PHPMailer();

                //Set SMPT settings
                $mail->isSMTP();
                $mail->Host = CONF_SMTP_HOST;
                $mail->Port = CONF_SMTP_PORT;
                // 2025-04-25 Ray King - changed charSet to CharSet
                $mail->CharSet = 'UTF-8';

                // Recipients
                $mail->setFrom(CONF_EMAIL_FROMADDRESS, 'PayaccSys Payroll');
                $mail->addAddress($payslipRow['email_address'], $payslipRow['alias']);

                // Add the pasylip as an attachment
                $mail->addAttachment($filename, 'payslip_' . str_replace('-', '', $payslipRow['to_date']) . '.pdf');

                //If payslip is encrypted, add a notice to the email body
                $passwordNotice = '';
                $passwordNoticePlainText = '';

                if ($shouldEncrypt && !empty($identityNumber)) {
                    $passwordNotice =
                        '<b>Important:</b> This document is password protected.<br>' .
                        'Use your South African ID number or your passport number to open the payslip.<br><br>';
                    $passwordNoticePlainText =
                        "Important: This document is password protected.\r\n" .
                        "Use your South African ID number or your passport number to open the payslip.\r\n\r\n";
                }

                // Set the email text
                $htmlBody =
                    'Dear ' . $payslipRow['alias'] . ',<br><br>' .
                    'Please find the attached payslip for <b>' . $payslipRow['full_names'] . ' ' . $payslipRow['last_name'] . '</b> for the period <b>' . $payslipRow['from_date'] . ' to ' . $payslipRow['to_date'] . '</b>.<br><br>' .
                    $passwordNotice .
                    'If you have any queries, please don\'t hesitate to contact us.<br><br>' .
                    'Regards,<br><br>' .
                    'HR Department,<br><br>' .
                    $companyName;

                $plainTexBody =
                    "Dear " . $payslipRow['alias'] . ",\r\n\r\n" .
                    "Please find the attached payslip for " . $payslipRow['full_names'] . " " . $payslipRow['last_name'] . " for the period " . $payslipRow['from_date'] . " to " . $payslipRow['to_date'] . ".\r\n\r\n" .
                    $passwordNoticePlainText .
                    "If you have any queries, please don\'t hesitate to contact us.\r\n\r\n" .
                    "Regards,\r\n\r\n" .
                    "HR Department,\r\n\r\n" .
                    $companyName;

                // Set the email content
                $mail->isHTML(true);    // Set email format to HTML
                $mail->Subject = $companyName . ' payslip for period ending ' . $payslipRow['to_date'];
                $mail->Body    = $htmlBody;
                $mail->AltBody = $plainTexBody;

                // Send the email
                $mail->send();

                // Delete the PDF
                unlink($filename);
            }

            // Delete the temp folder
            if (is_dir($destDir)) {
                $files = array_diff(scandir($destDir), array('.', '..'));
                foreach ($files as $file) {
                    if (file_exists($destDir . $file)) {
                        unlink($destDir . $file);
                    }
                }
                rmdir($destDir);
            }
            // Build final response

        }
        $response = ['ok' => true];

        if (!empty($encryptionWarnings)) {
            $response['warning'] =
                'Encryption skipped for: ' . implode(', ', $encryptionWarnings);
        }

        echo json_encode($response);
        return true;
    }

    // Function to process the specified payrun
    //
    // Required Parameters
    //  payrunId        The id of the payrun to process
    //
    // Optional Parameters
    //  None
    public function undoProcess($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];

        // Check if the specified payrun already been processed.
        $sqlQuery = 'SELECT processed_on FROM payruns WHERE id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() != 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        if ($sqlRow['processed_on'] === null) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' has not yet been processed.']));
            return false;
        }

        // // Check if transactions has been posted to accounting
        // $sqlQuery = 'SELECT id FROM accounting_export_history WHERE payrun_id = $1 LIMIT 1;';
        // $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        // if( !$sqlResult->isValid() ) {
        //     echo( json_encode(['ok' => false, 'error' => 'Database error.']) );
        //     return false;
        // }

        // if( $sqlResult->getRowCount() > 0 ) {
        //     echo( json_encode(['ok' => false, 'error' => 'One or more transactions from the payrun has already been posted to Lexpro Accounting.']) );
        //     return false;
        // }

        // Start transaction
        $db->startTransaction();

        // Lock the relevant tables
        $db->paramQuery('LOCK TABLE leave IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE loans IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payruns IN ACCESS EXCLUSIVE MODE', []);

        // Get all the payslips for the payrun
        $sqlQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.period, ' .
            'payslips.sars_year, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.status_code, ' .
            'payslips.payment_period_code, ' .
            'payslips.payment_period_end_day, ' .
            'payslips.employee_id, ' .
            'employees.alias AS employee_name ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'WHERE ' .
            'payslips.payrun_id = $1 AND ' .
            'payslips.status_code = \'ACTI\' ' .
            'ORDER BY ' .
            'payslips.employee_id ASC, payslips.id ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $payrunId
        ]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        $payslips = [];
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            $payslips[] = [
                'id' => $sqlRow['id'],
                'fromDate' => $sqlRow['from_date'],
                'toDate' => $sqlRow['to_date']
            ];
        }

        // For every payslip in the payrun
        for ($i = 0; $i < count($payslips); $i++) {
            // Remove all leave generated by the payslip
            $sqlQuery = 'DELETE FROM leave WHERE payslip_id = $1;';
            $sqlResult = $db->paramQuery($sqlQuery, [
                $payslips[$i]['id']     // payslip_id
            ]);
            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            // Get the loan details of every loan, if any
            $sqlLoanQuery =
                'SELECT ' .
                'loans.id, ' .
                'loans.description, ' .
                'loans.loan_status_type_code, ' .
                'loans.loan_interest_type_code, ' .
                'loans.principal_amount, ' .
                'loans.adjust_loan_amount, ' .
                'loans.start_date ' .
                'FROM ' .
                'loans ' .
                'LEFT JOIN ' .
                'loan_payments ON loan_payments.loan_id = loans.id ' .
                'LEFT JOIN ' .
                'payslip_items ON payslip_items.id = loan_payments.payslip_item_id ' .
                'LEFT JOIN ' .
                'payslips ON payslips.id = payslip_items.payslip_id ' .
                'WHERE ' .
                'payslips.id = $1;';
            $sqlLoanResult = $db->paramQuery($sqlLoanQuery, [
                $payslips[$i]['id']
            ]);
            if (!$sqlLoanResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }

            // For every loan on the payslip
            while ($sqlLoanRow = $sqlLoanResult->fetchAssociative()) {
                // Get all the loan payments
                $sqlLoanPaymentsQuery =
                    'SELECT ' .
                    'COUNT(CASE WHEN loan_payments.payslip_item_id IS NOT NULL THEN loan_payments.id ELSE NULL END) AS num_payments, ' .
                    'SUM(loan_payments.interest_amount) AS total_interest, ' .
                    'SUM(loan_payments.paid_amount) AS total_paid, ' .
                    'MAX(loan_payments.paid_on) AS last_payment_date ' .
                    'FROM ' .
                    'loan_payments ' .
                    'WHERE ' .
                    'loan_payments.loan_id = $1 AND ' .
                    'loan_payments.paid_on <= $2;';
                $sqlLoanPaymentsResult = $db->paramQuery($sqlLoanPaymentsQuery, [
                    $sqlLoanRow['id'],          // loan_id
                    $payslips[$i]['toDate']     // paid_on
                ]);
                if (!$sqlLoanPaymentsResult->isValid()) {
                    return ['ok' => false, 'error' => 'Database error.'];
                }

                // Are there any payments on the loan?
                if ($sqlLoanPaymentsResult->getRowCount() > 0) {
                    // Was the loan marked as fully paid?
                    if ($sqlLoanRow['loan_status_type_code'] === 'PAID') {
                        // Reset the loan status to active
                        $sqlQuery = 'UPDATE loans SET loan_status_type_code = \'ACTI\', fully_paid_on = $1 WHERE id = $2;';
                        $sqlResult = $db->paramQuery($sqlQuery, [
                            null,               // fully_paid_on
                            $sqlLoanRow['id']   // id
                        ]);
                        if (!$sqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }
                    }
                }
            }
        }

        // Mark the specified payrun as processed
        $sqlQuery = 'UPDATE payruns SET processed_on = $1 WHERE id = $2;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            null,       // processed_on
            $payrunId   // id
        ]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Commit the sql transaction
        $db->commitTransaction();

        echo (json_encode(['ok' => true]));
        return true;
    }

    // Function to recreate a specified payslip
    //
    // Required Parameters
    //  payslipId           The id of the payslip for which to create items
    //
    // Optional Parameters
    //  None
    public function recreatePayslip($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            'payslipId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        // Get the PAYE Calculation method for the company
        $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
        $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        // Get the payslip details
        $sqlQuery =
            'SELECT ' .
            'payslips.payrun_id, ' .
            'payslips.employee_id, ' .
            'payslips.sars_year, ' .
            'payslips.period AS payslip_perdiod, ' .
            'payslips.employee_id, ' .
            'payslips.payment_period_code, ' .
            'payslips.payment_period_end_day, ' .
            'payruns.from_date, ' .
            'payruns.to_date ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payruns ON payruns.id = payslips.payrun_id ' .
            'WHERE ' .
            'payslips.id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $data['payslipId']  // id
        ]);

        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $startDate = new DateTime($sqlRow['from_date']);
        $endDate = new DateTime($sqlRow['to_date']);
        $employeeId = $sqlRow['employee_id'];
        $sarsYear = $sqlRow['sars_year'];
        $payslipPeriod = $sqlRow['payslip_perdiod'];
        $payslipPeriodCode = $sqlRow['payment_period_code'];
        $payslipPaymentDay = $sqlRow['payment_period_end_day'];
        $payrunId = $sqlRow['payrun_id'];
        $payslips = [];

        // Get the payslips for the payrun
        $result = $this->generatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $startDate, $endDate, null, $payrunId);
        if ($result['ok'] !== true) {
            echo (json_encode(['ok' => false, 'error' => $result['error']]));
            return false;
        }

        // Find the specified payslip in the list of generated ones
        for ($i = 0; $i < count($result['payslips']); $i++) {
            // Is it not the right employee?
            if ($result['payslips'][$i]['employee']['id'] !== $employeeId) continue;

            // Was the employee's payment period changed?
            if ($result['payslips'][$i]['taxPeriod']['type'] != $payslipPeriodCode) {
                // Calculate the start and end dates of the period of the original payslip
                $paymentPeriodStartDate = null;
                $paymentPeriodEndDate = null;
                if ($payslipPeriodCode == 'MONT') {
                    $paymentPeriodStartDate = new DateTime(($startDate->format('Y') . '-' . $payslipPeriod . '-01'));
                    $daysInMonth = $startDate->format('t');
                    $paymentPeriodEndDate = new DateTime(($startDate->format('Y') . '-' . $payslipPeriod . '-' . $daysInMonth));

                    // Does the new payslip fall inside the specified period?
                    if (((new DateTime($result['payslips'][$i]['fromDate']) >= $paymentPeriodStartDate) &&
                            (new DateTime($result['payslips'][$i]['fromDate']) <= $paymentPeriodEndDate)) ||
                        ((new DateTime($result['payslips'][$i]['toDate']) >= $paymentPeriodStartDate) &&
                            (new DateTime($result['payslips'][$i]['toDate']) <= $paymentPeriodEndDate))
                    ) {
                        // Add the payslip to the array (we do this beacuse, if the employees payment period was 
                        // changed, one payslip may be replaced by multiple ones)
                        $payslips[] = $result['payslips'][$i];
                    }
                } else if ($payslipPeriodCode == 'WEEK') {
                    $paymentPeriodStartDate = new DateTime();
                    $paymentPeriodStartDate->setISODate($startDate->format('Y'), $payslipPeriod);
                    $paymentPeriodEndDate = new DateTime($paymentPeriodStartDate->format('Y-m-d'));
                    $paymentPeriodEndDate->modify('+6 days');

                    // Does the new payslip fall inside the specified period?
                    if ((($paymentPeriodStartDate >= new DateTime($result['payslips'][$i]['fromDate'])) &&
                            ($paymentPeriodStartDate <= new DateTime($result['payslips'][$i]['toDate']))) ||
                        (($paymentPeriodEndDate >= new DateTime($result['payslips'][$i]['fromDate'])) &&
                            ($paymentPeriodEndDate <= new DateTime($result['payslips'][$i]['toDate'])))
                    ) {
                        // Add the payslip to the array (we do this beacuse, if the employees payment period was 
                        // changed, one payslip may be replaced by multiple ones)
                        $payslips[] = $result['payslips'][$i];
                    }
                } else if ($payslipPeriodCode == 'BWEE') {
                    $paymentPeriodStartDate = new DateTime();
                    $paymentPeriodStartDate->setISODate($startDate->format('Y'), $payslipPeriod);
                    $paymentPeriodEndDate = new DateTime($paymentPeriodStartDate->format('Y-m-d'));
                    $paymentPeriodEndDate->modify('+13 days');

                    // Does the new payslip fall inside the specified period?
                    if ((($paymentPeriodStartDate >= new DateTime($result['payslips'][$i]['fromDate'])) &&
                            ($paymentPeriodStartDate <= new DateTime($result['payslips'][$i]['toDate']))) ||
                        (($paymentPeriodEndDate >= new DateTime($result['payslips'][$i]['fromDate'])) &&
                            ($paymentPeriodEndDate <= new DateTime($result['payslips'][$i]['toDate'])))
                    ) {
                        // Add the payslip to the array (we do this beacuse, if the employees payment period was 
                        // changed, one payslip may be replaced by multiple ones)
                        $payslips[] = $result['payslips'][$i];
                    }
                }
            } else {
                // Was the specified payslip found?
                if (($result['payslips'][$i]['taxPeriod']['taxYear'] == $sarsYear) &&
                    ($result['payslips'][$i]['taxPeriod']['number'] == $payslipPeriod)
                ) {
                    // Add the payslip to the array (we do this beacuse, if the employees payment period was 
                    // changed, one payslip may be replaced by multiple ones)
                    $payslips[] = $result['payslips'][$i];
                    break;
                }
            }
        }

        // Debugging: 
        // error_log('Generated payslips: ' . json_encode($result['payslips']));

        echo (json_encode(['ok' => true, 'payslips' => $payslips]));
        return true;
    }

    // Function to recreate the payslip items for a given payslip
    //
    // Required Parameters
    //  payslipId           The id of the payslip for which to create items
    //
    // Optional Parameters
    //  None
    public function recreatePayslipItems($data, $user, $db)
    {

        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            'payslipId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        // Get the PAYE Calculation method for the company
        $sqlQuery = 'SELECT paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        // Get the payslip details
        $sqlQuery =
            'SELECT ' .
            'payslips.payrun_id, ' .
            'payslips.employee_id, ' .
            'payslips.sars_year, ' .
            'payslips.period AS payslip_perdiod, ' .
            'payslips.employee_id, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.paye_bonus_calculation_type_code, ' .
            'employees.id AS employee_id, ' .
            'EXTRACT(YEAR FROM age(payruns.to_date, employees.date_of_birth)) AS employee_age, ' .
            'employees.payment_period_end_day AS employee_payment_period_end_day, ' .
            'employees.payment_period_code AS employee_payment_period ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'payruns ON payruns.id = payslips.payrun_id ' .
            'WHERE ' .
            'payslips.id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $data['payslipId']  // id
        ]);

        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Set the payslip details
        $sqlRow = $sqlResult->fetchAssociative();
        $payslip = [
            'employee' => [
                'id' => $sqlRow['employee_id'],
                'age' => $sqlRow['employee_age'],
                'paymentPeriodEndDay' => $sqlRow['employee_payment_period_end_day']
            ],
            'taxPeriod' => [
                'type' => $sqlRow['employee_payment_period'],
                'number' => $sqlRow['payslip_perdiod'],
                'taxYear' => $sqlRow['sars_year']
            ],
            'payeBonusCalculationTypeCode' => $sqlRow['paye_bonus_calculation_type_code'],
            'fromDate' => $sqlRow['from_date'],
            'toDate' =>   $sqlRow['to_date'],
            'items' => []
        ];

        // NOTE: 
        //
        // The loan calculation section is simply to help fascilitate loan calculations where
        // an employee has more than one loan payment per payrun, these values will be discarded
        // when the payslip is stored
        $payslip['loanCalculation'] = [
            'loanId' => null,
            'numLoanPaymentsMade' => 0,
            'totalLoanCapitalPaid' => 0.00
        ];

        // Generate the payslip items for the specified payslip and get the result
        $result = $this->generatePayslipItems($db, $payslip, $payeBonusCalculationTypeCode);
        if ($result['ok'] !== true) {
            echo (json_encode(['ok' => false, 'error' => $result['error']]));
            return false;
        }

        echo (json_encode(['ok' => true, 'payslipItems' => $result['payslipItems']]));
        return true;
    }

    // Function to calculate PAYE, UIF and SDL items for a payslip
    //
    // Required Parameters
    //  payslips                An array of payslips
    //
    //                          payslip = [
    //                              fromDate => '2019-01-01',
    //                              toDate => '2019-01-31',
    //                              employee => [
    //                                  age => 21
    //                              ],
    //                              taxPeriod => [
    //                                  type => 'MONT',
    //                                  number => 11,
    //                                  taxYear => 2018
    //                              ],
    //                              items => [
    //                                  category => [
    //                                      code => 'INCO'
    //                                  ],
    //                                  type => [
    //                                      code => '1001',
    //                                      unitCode => 'PHOU'
    //                                  ],
    //                                  accrualDate => '2019-01-01',
    //                                  description => 'Hourly Wage',
    //                                  units => 10.00,
    //                                  rate => 100.00,
    //                                  amount => 1000.00
    //                              ]
    //                          ]
    //
    // Optional Parameters
    //  None
    public function calculatePayslips($data, $user, $db)
    {

        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            'payslips' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                    'is_encrypted' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false],
                    'fromDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
                    'toDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
                    'employee' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                        'age' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => false],
                        'paymentPeriodEndDay' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                    ]],
                    'taxPeriod' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                        'type' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
                        'number' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                        'taxYear' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]
                    ]],
                    'items' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                        ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                            'category' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                'code' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
                            ]],
                            'type' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                'code' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
                                'unitCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
                            ]],
                            'providentFund' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true],
                                'employeeAmount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                                'employerAmount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                                'rfiItems' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                                    ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                        'payslipItemTypeCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
                                        'percentage' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => false]
                                    ]]
                                ]]
                            ]],
                            'loan' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true]
                            ]],
                            'accrualDate' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => true],
                            'description' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => false],
                            'units' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                            'rate' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                            'amount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true]
                        ]]
                    ]]
                ]]
            ]]
        ]);

        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        // Get the PAYE Calculation method for the company
        $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
        $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        // Re-calculate the payslips
        $result = $this->recalculatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $data['payslips']);
        if ($result['ok'] !== true) {
            echo (json_encode(['ok' => false, 'error' => $result['error']]));
            return false;
        }
        $payslips = $result['payslips'];

        // Return the result
        echo (json_encode(['ok' => true, 'payslips' => $payslips]));
        return true;
    }

    // Function to calculate PAYE, UIF and SDL items for a payslip
    //
    // Required Parameters
    //  payslip                 An array describing the payslip
    //
    //                          payslip = [
    //                              fromDate => '2019-01-01',
    //                              toDate => '2019-01-31',
    //                              employee => [
    //                                  age => 21
    //                              ],
    //                              taxPeriod => [
    //                                  type => 'MONT',
    //                                  number => 11,
    //                                  taxYear => 2018
    //                              ],
    //                              items => [
    //                                  category => [
    //                                      code => 'INCO'
    //                                  ],
    //                                  type => [
    //                                      code => '1001',
    //                                      unitCode => 'PHOU'
    //                                  ],
    //                                  accrualDate => '2019-01-01',
    //                                  description => 'Hourly Wage',
    //                                  units => 10.00,
    //                                  rate => 100.00,
    //                                  amount => 1000.00
    //                              ]
    //                          ]
    //
    // Optional Parameters
    //  None
    public function calculatePayslipItems($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            'payslip' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                'fromDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
                'toDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
                'employee' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                    'age' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => false],
                    'paymentPeriodEndDay' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                ]],
                'taxPeriod' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                    'type' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
                    'number' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                    'taxYear' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]
                ]],
                'items' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                    ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                        'category' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                            'code' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
                        ]],
                        'type' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                            'code' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
                            'unitCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
                        ]],
                        'providentFund' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                            'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true],
                            'employeeAmount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                            'employerAmount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                            'rfiItems' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                                ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                                    'payslipItemTypeCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
                                    'percentage' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => false]
                                ]]
                            ]]
                        ]],
                        'loan' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                            'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true]
                        ]],
                        'accrualDate' => ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => true],
                        'description' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => false],
                        'units' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                        'rate' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true],
                        'amount' => ['type' => Json::TYPE_NUMERIC, 'required' => true, 'nullable' => true]
                    ]]
                ]]
            ]]
        ]);

        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        // Get the PAYE Calculation method for the company
        $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
        $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        // Re-calculate the payslips
        $result = $this->recalculatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, [$data['payslip']]);
        if ($result['ok'] !== true) {
            echo (json_encode(['ok' => false, 'error' => $result['error']]));
            return false;
        }
        $payslips = $result['payslips'];

        // Return the result
        echo (json_encode(['ok' => true, 'payslips' => $payslips]));
        return true;
    }

    // Function to get payrun exceptions, if any
    //
    // Required Parameters
    //  payrunId        The id of the payrun whose payslips to email
    //
    // Optional Parameters
    //  None
    //
    // Returns
    //  [
    //      'description',              // A description of the exception
    //      'payslip' => [
    //          'id',                   // The id of the payslip that caused the exception, if any
    //          'fromDate',             // The from date of the payslip that caused the exception
    //          'toDate'                // The to date of the payslip that caused the exception
    //      ],
    //      'employee' => [
    //          'id',                   // The id of the employee that caused the exception
    //          'name'                  // The name of the employee that caused the exception
    //      ]
    //  ]
    public function getExceptions($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]

            // Optional parameters
            // ...
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];
        $exceptions = [];

        // Load the payrun from the payruns table
        $sqlQuery =
            'SELECT ' .
            'payruns.description, ' .
            'payruns.from_date, ' .
            'payruns.to_date, ' .
            'payruns.department_id, ' .
            'payruns.created_on, ' .
            'payruns.processed_on ' .
            'FROM ' .
            'payruns ' .
            'WHERE ' .
            'payruns.id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Check if the payrun was found
        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' not found.']));
            return false;
        }

        // Remember the payrun details
        $sqlRow = $sqlResult->fetchAssociative();
        $startDate = new DateTime($sqlRow['from_date']);
        $endDate = new DateTime($sqlRow['to_date']);
        $departmentId = $sqlRow['department_id'];

        // Get the PAYE Calculation method for the company
        $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        if ($sqlResult->getRowCount() !== 1) {
            echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
            return false;
        }

        $sqlRow = $sqlResult->fetchAssociative();
        $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
        $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

        // NOTE:
        //
        // We need to check if the payslip items have changed. However, since we allow payslips to be 
        // modified after being generated, we won't be able to do so unless we distinguish between 
        // generated items and user added items (which we don't do at the moment). Once we do, we'll be 
        // able to check if the generated items have changed, meaning that changes were made to the 
        // employees income or deductions, and give an exception accordingly.

        // Generate a full set of payslips for the payrun from scratch
        $result = $this->generatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $startDate, $endDate, $departmentId, $payrunId);
        if ($result['ok'] !== true) {
            echo (json_encode(['ok' => false, 'error' => $result['error']]));
            return false;
        }
        $generatedPayslips = $result['payslips'];

        $payslips = [];
        $oldEmployeeId = null;

        // Get the actual payslips for the payrun from the database
        $payslipQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.period, ' .
            'payslips.sars_year, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.status_code, ' .
            'payslip_status_codes.name AS status_name, ' .
            'payslips.payment_period_code, ' .
            'payslips.payment_period_end_day, ' .
            'payslips.paye_bonus_calculation_type_code, ' .
            'payslips.employee_id, ' .
            'employees.alias AS employee_name, ' .
            'EXTRACT(YEAR FROM age(payslips.to_date, employees.date_of_birth)) AS employee_age, ' .
            'employees.employment_start_date, ' .
            'employees.employment_end_date, ' .
            'employees.email_address ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payslip_status_codes ON payslip_status_codes.code = payslips.status_code ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'WHERE ' .
            'payslips.payrun_id = $1 ' .
            'ORDER BY ' .
            'payslips.employee_id ASC, payslips.id ASC;';
        $payslipResult = $db->paramQuery($payslipQuery, [
            $payrunId
        ]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Check every payslip for exceptions and eliminate the payslips that are already in the database
        while ($payslipRow = $payslipResult->fetchAssociative()) {
            // Is it a new employee?
            if ($oldEmployeeId != $payslipRow['employee_id']) {
                // Reset the payslips
                $payslips = [];
            }

            // Set the payslip details
            $payslip = [
                'id' => $payslipRow['id'],
                'statusCode' => $payslipRow['status_code'],
                'statusName' => $payslipRow['status_name'],
                'employee' => [
                    'id' => $payslipRow['employee_id'],
                    'name' => $payslipRow['employee_name'],
                    'age' => $payslipRow['employee_age'],
                    'paymentPeriodEndDay' => $payslipRow['payment_period_end_day'],
                    'emailAddress' => $payslipRow['email_address']
                ],
                'taxPeriod' => [
                    'type' => $payslipRow['payment_period_code'],
                    'number' => $payslipRow['period'],
                    'taxYear' => $payslipRow['sars_year']
                ],
                'payeBonusCalculationTypeCode' => $payslipRow['paye_bonus_calculation_type_code'],
                'fromDate' => $payslipRow['from_date'],
                'toDate' => $payslipRow['to_date'],
                'items' => []
            ];

            // Is there a PAYE tax table available for the payslip date?
            $taxTableAvailable = \PayslipUtil\isPayeTaxYearAvailable(
                new DateTime($payslipRow['to_date'])
            );

            if (!$taxTableAvailable) {
                // Add an exception
                $exceptions[] = [
                    'description' =>
                    'No PAYE tax table available for the ' .
                        $payslipRow['sars_year'] .
                        ' tax year. Therefore PAYE could not be calculated.',
                    'payslip' => [
                        'id' => $payslipRow['id'],
                        'fromDate' => $payslipRow['from_date'],
                        'toDate' => $payslipRow['to_date']
                    ],
                    'employee' => [
                        'id' => $payslipRow['employee_id'],
                        'name' => $payslipRow['employee_name']
                    ]
                ];
            }

            // Is it an active payslip?
            if ($payslipRow['status_code'] === 'ACTI') {
                // Was the specified employee dismissed before the payrun?
                if (($payslipRow['employment_end_date'] != null) && ($payslipRow['employment_end_date'] < $startDate->format('Y-m-d'))) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'Employee dismissed prior to payrun',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Was the specified employee employeed before the payrun?
                if ($payslipRow['employment_start_date'] > $endDate->format('Y-m-d')) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'Employee employed after payrun',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Get all the items for the specified payslip
                $itemQuery =
                    'SELECT DISTINCT ' .
                    'payslip_items.id, ' .
                    'payslip_items.payslip_item_type_code, ' .
                    'payslip_item_types.payslip_item_unit_code, ' .
                    'payslip_item_types.payslip_category_code, ' .
                    'payslip_items.description, ' .
                    'payslip_items.accrual_date, ' .
                    'payslip_items.auto_calculate, ' .
                    'payslip_items.units, ' .
                    'payslip_items.rate, ' .
                    'payslip_items.total, ' .
                    'payslip_items.include_in_nett_pay, ' .
                    'payslip_items.provident_fund_id, ' .
                    'payslip_categories AS payslip_category_name, ' .
                    'payslip_categories.code, ' .
                    'array_position(ARRAY[\'INCO\',\'DEDU\',\'CONT\',\'FBEN\',\'ALLO\'], payslip_categories.code::text) AS custom_sort ' .
                    'FROM ' .
                    'payslip_items ' .
                    'LEFT JOIN ' .
                    'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
                    'LEFT JOIN ' .
                    'payslip_categories ON payslip_item_types.payslip_category_code = payslip_categories.code ' .
                    'WHERE ' .
                    'payslip_items.payslip_id = $1 ' .
                    'ORDER BY ' .
                    'custom_sort, payslip_items.payslip_item_type_code ASC, payslip_items.description ASC;';
                $itemResult = $db->paramQuery($itemQuery, [
                    $payslipRow['id']
                ]);
                if (!$itemResult->isValid()) {
                    echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                    return false;
                }

                // Check the required payslip items
                $items = [];
                $numItems = 0;
                $numPayeItems = 0;
                $numEmployeeUifItems = 0;
                $numEmployerUifItems = 0;
                $numSdlItems = false;
                $numEmployeeProvidentFundItems = 0;
                $numEmployerProvidentFundItems = 0;
                // $overtimeHoursWorked = 0.0;
                $totalIncome = 0.0;
                $totalPaye = 0.0;
                $totalDeductions = 0.0;
                $rfiItemExceptionProvidentFundId = null;

                while ($itemRow = $itemResult->fetchAssociative()) {
                    $providentFundId = $itemRow['provident_fund_id'];
                    $employeeAmount = null;
                    $employerAmount = null;
                    $rfiItems = [];

                    // Get the provident fund details
                    if ($providentFundId !== null) {
                        // Load the provident fund details
                        $providentFundSqlQuery =
                            'SELECT ' .
                            'provident_funds.name, ' .
                            'provident_funds.provident_fund_calculation_type_code, ' .
                            'provident_funds.employee_amount, ' .
                            'provident_funds.employer_amount, ' .
                            'provident_funds.category_factor, ' .
                            'provident_funds.is_active ' .
                            'FROM ' .
                            'provident_funds ' .
                            'WHERE ' .
                            'provident_funds.id = $1 ' .
                            'ORDER BY ' .
                            'provident_funds.name ASC;';
                        $providentFundSqlResult = $db->paramQuery($providentFundSqlQuery, [$providentFundId]);
                        if (!$providentFundSqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }

                        $providentFundSqlRow = $providentFundSqlResult->fetchAssociative();

                        // Is the provident fund not active?
                        if ($providentFundSqlRow['is_active'] !== true) {
                            // Add an exception
                            $exceptions[] = [
                                'description' => 'Provident fund \'' . $providentFundSqlRow['name'] . '\' is not active',
                                'payslip' => [
                                    'id' =>  $payslipRow['id'],
                                    'fromDate' =>  $payslipRow['from_date'],
                                    'toDate' =>  $payslipRow['to_date']
                                ],
                                'employee' => [
                                    'id' =>  $payslipRow['employee_id'],
                                    'name' =>  $payslipRow['employee_name']
                                ]
                            ];
                        }

                        $employeeAmount = doubleval($providentFundSqlRow['employee_amount']);
                        $employerAmount = doubleval($providentFundSqlRow['employer_amount']);

                        // Is the provident fund calculation based on retirement fund income items?
                        if ($providentFundSqlRow['provident_fund_calculation_type_code'] === 'PRFI') {
                            // Get all the relevant retirement fund income items
                            $rfiItemSqlQuery =
                                'SELECT ' .
                                'payslip_config_items.payslip_item_type_code, ' .
                                'employee_rfi_items.percentage ' .
                                'FROM ' .
                                'payslip_config_items ' .
                                'LEFT JOIN ' .
                                'employee_rfi_items ON employee_rfi_items.payslip_config_item_id = payslip_config_items.id AND ' .
                                'employee_rfi_items.provident_fund_id = $1 ' .
                                'WHERE ' .
                                'employee_rfi_items.id IS NOT NULL AND ' .
                                'payslip_config_items.employee_id = $2;';
                            $rfiItemSqlResult = $db->paramQuery($rfiItemSqlQuery, [$providentFundId, $payslipRow['employee_id']]);
                            if (!$rfiItemSqlResult->isValid()) {
                                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                                return false;
                            }

                            while ($rfiItemSqlRow = $rfiItemSqlResult->fetchAssociative()) {
                                $rfiItems[] = [
                                    'payslipItemTypeCode'  => $rfiItemSqlRow['payslip_item_type_code'],
                                    'percentage' => $rfiItemSqlRow['percentage']
                                ];
                            }
                        }
                    }

                    // Add the payslip items
                    $units = $itemRow['units'];
                    if ($units !== null) $units = doubleval($units);

                    $rate = $itemRow['rate'];
                    if ($rate !== null) $rate = doubleval($rate);

                    $amount = $itemRow['total'];
                    if ($amount !== null) $amount = doubleval($amount);

                    $items[] = [
                        'id' => $itemRow['id'],
                        'type' => [
                            'code' => $itemRow['payslip_item_type_code'],
                            'unitCode' => $itemRow['payslip_item_unit_code'],
                        ],
                        'category' => [
                            'code' => $itemRow['payslip_category_code'],
                            'name' => $itemRow['payslip_category_name']
                        ],
                        'providentFund' => [
                            'id' => $itemRow['provident_fund_id'],
                            'employeeAmount' => $employeeAmount,
                            'employerAmount' => $employerAmount,
                            'rfiItems' => $rfiItems
                        ],
                        'loan' => [
                            'id' => null
                        ],
                        'description' => $itemRow['description'],
                        'accrualDate' => $itemRow['accrual_date'],
                        'autoCalculate' => $itemRow['auto_calculate'],
                        'units' => $units,
                        'rate' => $rate,
                        'amount' => $amount,
                        'includeInNettPay' => $itemRow['include_in_nett_pay']
                    ];

                    // Count number of payslip items
                    $numItems = $numItems + 1;

                    // Calculate total income and deductions
                    if (($itemRow['payslip_category_code'] === 'INCO') || ($itemRow['payslip_category_code'] === 'ALLO')) {
                        $totalIncome = $totalIncome + $itemRow['total'];
                    } else if ($itemRow['payslip_category_code'] === 'DEDU') {
                        $totalDeductions = $totalDeductions + $itemRow['total'];
                    }

                    // // Does the payslip have overtime?
                    // if( $itemRow['payslip_item_type_code'] === '1005' ) {
                    //     $overtimeHoursWorked = $units;
                    // }

                    // Does the payslip have PAYE?
                    if ($itemRow['payslip_item_type_code'] === '2000') {
                        $numPayeItems = $numPayeItems + 1;
                        $totalPaye = $totalPaye + $itemRow['total'];
                    }

                    // Does the payslip have employee UIF?
                    if ($itemRow['payslip_item_type_code'] === '2002') {
                        $numEmployeeUifItems = $numEmployeeUifItems + 1;
                    }

                    // Does the payslip have employer UIF?
                    if ($itemRow['payslip_item_type_code'] === '3001') {
                        $numEmployerUifItems = $numEmployerUifItems + 1;
                    }

                    // Does the payslip have SDL?
                    if ($itemRow['payslip_item_type_code'] === '3002') {
                        $numSdlItems = $numSdlItems + 1;
                    }

                    // Does the payslip have employee provident fund?
                    if ($itemRow['payslip_item_type_code'] === '2006') {
                        $numEmployeeProvidentFundItems = $numEmployeeProvidentFundItems + 1;
                    }

                    // Does the payslip have employer provident fund?
                    if ($itemRow['payslip_item_type_code'] === '4002') {
                        $numEmployerProvidentFundItems = $numEmployerProvidentFundItems + 1;
                    }

                    // Is it a provident fund item?
                    if (($itemRow['payslip_item_type_code'] === '2006') || ($itemRow['payslip_item_type_code'] === '4002')) {
                        // Should the item be auto calculated but no income items were specified?
                        if (($itemRow['auto_calculate'] === true) && (count($rfiItems) < 1) && ($rfiItemExceptionProvidentFundId !== $providentFundId)) {
                            // Add an exception
                            $exceptions[] = [
                                'description' => 'No RFI items for \'' . $providentFundSqlRow['name'] . '\'',
                                'payslip' => [
                                    'id' => $payslipRow['id'],
                                    'fromDate' => $payslipRow['from_date'],
                                    'toDate' => $payslipRow['to_date']
                                ],
                                'employee' => [
                                    'id' => $payslipRow['employee_id'],
                                    'name' => $payslipRow['employee_name']
                                ]
                            ];

                            // Don't add the same exception twice for a payslip
                            $rfiItemExceptionProvidentFundId = $providentFundId;
                        }
                    }
                }

                // Add the payslip items to the payslip
                $payslip['items'] = $items;

                // Add the payslip to the aray of payslips
                $payslips[] = $payslip;

                // Are there no payslip items?
                if ($numItems < 1) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'No payslip items',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Was the specified employee employed before the payrun?
                if ($payslipRow['employment_start_date'] > $startDate->format('Y-m-d') && $payslipRow['employment_start_date'] <= $endDate->format('Y-m-d')) {
                    // Add a warning for employees who started in the middle of the month
                    $exceptions[] = [
                        'description' => 'Employee did not work the full month',
                        'payslip' => [
                            'id' => $payslipRow['id'],
                            'fromDate' => $payslipRow['from_date'],
                            'toDate' => $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' => $payslipRow['employee_id'],
                            'name' => $payslipRow['employee_name']
                        ]
                    ];
                }

                // // Were too many overtime hours worked (maximum of three hours per day or 10 hours per week)?
                // if( ($overtimeHoursWorked != NULL) && ($overtimeHoursWorked > 10.0) ) {
                //     // Add an exception
                //     $exceptions[] = [
                //         'description' => 'Too many overtime hours worked (',
                //         'payslip' => [
                //             'id' =>  $payslipRow['id'],
                //             'fromDate' =>  $payslipRow['from_date'],
                //             'toDate' =>  $payslipRow['to_date']
                //         ],
                //         'employee' => [
                //             'id' =>  $payslipRow['employee_id'],
                //             'name' =>  $payslipRow['employee_name']
                //         ]
                //     ];
                // }

                // Is there no income?
                if ($totalIncome < 0.01) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'No income',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                } else {
                    // Check if income is in proportion to previous income
                    $incomeQuery =
                        'SELECT ' .
                        'SUM(payslip_items.total) AS income_total ' .
                        'FROM ' .
                        'payslips ' .
                        'LEFT JOIN ' .
                        'payruns ON payruns.id = payslips.payrun_id ' .
                        'LEFT JOIN ' .
                        'payslip_items ON payslip_items.payslip_id = payslips.id ' .
                        'LEFT JOIN ' .
                        'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
                        'WHERE ' .
                        '(payslip_item_types.payslip_category_code = \'INCO\' OR ' .
                        'payslip_item_types.payslip_category_code = \'ALLO\') AND ' .
                        'payruns.id != $1 AND ' .
                        'payslips.employee_id = $2 AND ' .
                        'payslips.to_date < $3 ' .
                        'GROUP BY ' .
                        'payslips.to_date ' .
                        'ORDER BY ' .
                        'payslips.to_date DESC ' .
                        'LIMIT 1;';
                    $incomeResult = $db->paramQuery($incomeQuery, [
                        $payrunId,
                        $payslipRow['employee_id'],
                        $payslipRow['from_date']
                    ]);
                    if (!$sqlResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }

                    // Was previous income found?
                    if ($incomeResult->getRowCount() > 0) {
                        $incomeRow = $incomeResult->fetchAssociative();
                        $previousTotalIncome = (float)$incomeRow['income_total'];

                        // Is income much less than previous income?
                        if ((float)$totalIncome < ($previousTotalIncome - ($previousTotalIncome * 50 / 100))) {
                            // Add an exception
                            $exceptions[] = [
                                'description' => ('Nett income less than 50% of previous'),
                                'payslip' => [
                                    'id' =>  $payslipRow['id'],
                                    'fromDate' =>  $payslipRow['from_date'],
                                    'toDate' =>  $payslipRow['to_date']
                                ],
                                'employee' => [
                                    'id' =>  $payslipRow['employee_id'],
                                    'name' =>  $payslipRow['employee_name']
                                ]
                            ];
                        }
                        // Is income much more than previous income?
                        else if ((float)$totalIncome > ($previousTotalIncome + ($previousTotalIncome * 50 / 100))) {
                            // Add an exception
                            $exceptions[] = [
                                'description' => ('Nett income more than 50% of previous'),
                                'payslip' => [
                                    'id' =>  $payslipRow['id'],
                                    'fromDate' =>  $payslipRow['from_date'],
                                    'toDate' =>  $payslipRow['to_date']
                                ],
                                'employee' => [
                                    'id' =>  $payslipRow['employee_id'],
                                    'name' =>  $payslipRow['employee_name']
                                ]
                            ];
                        }
                    }
                }

                // Are there more deductions than income?
                if ($totalDeductions > $totalIncome) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => ('Deductions > income (' . $totalDeductions . ' > ' . $totalIncome . ')'),
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Was the tax averaging method be used?
                $payeAmount = 0;
                if ($payeCalculationTypeCode === 'AVER') {
                    // Calculate the average tax payment for the given month
                    $result = $this->calculateAverageTaxPayment($db, $payslipRow['employee_id'], $payslipRow['to_date'], $payslips, $payeBonusCalculationTypeCode);
                    if ($result['ok'] !== true) {
                        return ['ok' => false, 'error' => $result['error']];
                    }

                    $payeAmount = null;
                    if ($result['payment'] !== null) {
                        $payeAmount = doubleval($result['payment']);
                    }
                } else {
                    // Get the amount of PAYE payable
                    $payslipTotals = \PayslipUtil\calculatePayslipTotals($payslip);
                    $payeAmount = $payslipTotals['paye'];
                }

                // Check if OD Debit amount exists and exceeds PAYE payable
                $odDebitTotal = 0.0;

                foreach ($items as $item) {
                    if ($item['type']['code'] === '2010') {
                        $odDebitTotal += (float)$item['amount'];
                    }
                }

                if ($odDebitTotal > 0.00 && $odDebitTotal > $payeAmount) {

                    $exceptions[] = [
                        'description' => 'OD Debit exceeds PAYE payable (' .
                            number_format($odDebitTotal, 2) .
                            ' > ' .
                            number_format($payeAmount, 2) . ')',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Is PAYE payable?
                if ($payeAmount > 0.009) {
                    // Was there no PAYE for the specified payslip?
                    if ($numPayeItems < 1) {
                        // Add an exception
                        $exceptions[] = [
                            'description' => 'No PAYE (' . $payeAmount . ' estimated)',
                            'payslip' => [
                                'id' =>  $payslipRow['id'],
                                'fromDate' =>  $payslipRow['from_date'],
                                'toDate' =>  $payslipRow['to_date']
                            ],
                            'employee' => [
                                'id' =>  $payslipRow['employee_id'],
                                'name' =>  $payslipRow['employee_name']
                            ]
                        ];
                    }
                    // Is the PAYE amount incorrect?
                    else if ($payeAmount != $totalPaye) {
                        // Add an exception
                        $exceptions[] = [
                            'description' => 'Incorrect PAYE (' . $totalPaye . ' vs ' . $payeAmount . ' estimate)',
                            'payslip' => [
                                'id' =>  $payslipRow['id'],
                                'fromDate' =>  $payslipRow['from_date'],
                                'toDate' =>  $payslipRow['to_date']
                            ],
                            'employee' => [
                                'id' =>  $payslipRow['employee_id'],
                                'name' =>  $payslipRow['employee_name']
                            ]
                        ];
                    } else {
                        // Is there a bonus or leave payout item payable
                        for ($k = 0; $k < count($payslip['items']); $k++) {
                            // Is there an annual payment?
                            if ($payslip['items'][$k]['type']['code'] == '1004' || $payslip['items'][$k]['type']['code'] == '1006') {
                                // Remove the annual payment or leave payout from the payslip
                                $tmpPayslip = $payslip;
                                array_splice($tmpPayslip['items'], $k, 1);

                                // Get the amount of PAYE payable without the bonus payment included
                                $tmpPayslipTotals = \PayslipUtil\calculatePayslipTotals($tmpPayslip);

                                // Is there no tax payable?
                                if ($tmpPayslipTotals['paye'] <= 0.00) {
                                    // Add an exception
                                    $exceptions[] = [
                                        'description' => 'Employee over tax threshold due to annual payment',  // '\'' . $payslip['items'][$k]['description'] . '\' puts the employee over the tax threshold',
                                        'payslip' => [
                                            'id' =>  $payslipRow['id'],
                                            'fromDate' =>  $payslipRow['from_date'],
                                            'toDate' =>  $payslipRow['to_date']
                                        ],
                                        'employee' => [
                                            'id' =>  $payslipRow['employee_id'],
                                            'name' =>  $payslipRow['employee_name']
                                        ]
                                    ];
                                }
                            }
                            break;
                        }
                    }
                }

                // Was there more than one PAYE items for the specified payslip?
                if ($numPayeItems > 1) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'Possible duplicate PAYE item',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Was there no employee UIF for the specified payslip?
                if ($numEmployeeUifItems < 1) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'No employee UIF',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }
                // Was there more than one employee UIF for the specified payslip?
                else if ($numEmployeeUifItems > 1) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'Possible duplicate employee UIF',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Was there no employeer UIF for the specified payslip?
                if ($numEmployerUifItems < 1) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'No employer UIF contribution',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }
                // Was there more than one employer UIF for the specified payslip?
                else if ($numEmployerUifItems > 1) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'Possible duplicate employer UIF',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Was there no SDL for the specified payslip?
                if ($numSdlItems < 1) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'No SDL',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                } else if ($numSdlItems > 1) {
                    // Add an exception
                    $exceptions[] = [
                        'description' => 'Possible duplicate SDL',
                        'payslip' => [
                            'id' =>  $payslipRow['id'],
                            'fromDate' =>  $payslipRow['from_date'],
                            'toDate' =>  $payslipRow['to_date']
                        ],
                        'employee' => [
                            'id' =>  $payslipRow['employee_id'],
                            'name' =>  $payslipRow['employee_name']
                        ]
                    ];
                }

                // Check provdent fund items

                // NOTE:
                // 
                // The following is already checked when the payslip is processed and doesn't
                // constitute an exception as much as an error. In other words, the user
                // should NEVER be able to process a payrun where payslip periods overlap
                //

                /*
                    // Check that the payslip isn't in conflict with any payslips from other payruns
                    $periodQuery = 
                        'SELECT DISTINCT ' .
                            'payruns.description AS payrun_description ' .
                        'FROM ' .
                            'payslips ' .
                        'LEFT JOIN ' .
                            'payruns ON payruns.id = payslips.payrun_id ' .
                        'WHERE ' .
                            'payruns.processed_on IS NOT NULL AND ' .
                            'payslips.payrun_id != $1 AND ' .
                            'payslips.employee_id = $2 AND ' .
                            'payslips.status_code = \'ACTI\' AND ' .
                            '( ' . 
                                '( ' . 
                                    'payslips.sars_year = $3 AND ' .
                                    'payslips.period = $4 ' .
                                ') OR ' .
                                '( ' . 
                                    '( ' . 
                                        'payslips.from_date >= $5 AND ' .
                                        'payslips.from_date <= $6 ' .
                                    ') OR ' .
                                    '( ' . 
                                        'payslips.to_date >= $5 AND ' .
                                        'payslips.to_date <= $6 ' .
                                    ') ' .
                                ') ' .
                            ');';
                    $periodResult = $db->paramQuery($periodQuery, [
                        $payrunId,
                        $payslipRow['employee_id'],
                        $payslipRow['sars_year'],
                        $payslipRow['period'],
                        $payslipRow['from_date'],
                        $payslipRow['to_date']
                    ]);
                    if( !$periodResult->isValid() ) {
                        echo( json_encode(['ok' => false, 'error' => 'Database error.']) );
                        return false;
                    }
                    
                    // If we have a row then that payslip is in conflict
                    if( $periodResult->getRowCount() >= 1 ) {
                        $periodRow = $periodResult->fetchAssociative();
                        $exceptions[] = [
                            'description' => 'Payslip period conflict with payslip from \'' . $periodRow['payrun_description'] . '\' payrun',
                            'payslip' => [
                                'id' =>  null,
                                'fromDate' => $payslipRow['from_date'],
                                'toDate' => $payslipRow['to_date']
                            ],
                            'employee' => [
                                'id' => $payslipRow['employee_id'],
                                'name' => $payslipRow['employee_name']
                            ]
                        ];
                    }
                    */
            }

            // For every generated payslip
            for ($i = 0; $i < count($generatedPayslips); $i++) {
                // Is the generated payslip for the same employee as an active payslip in the payrun?
                if ($generatedPayslips[$i]['employee']['id'] == $payslipRow['employee_id'] && $payslipRow['status_code'] === 'ACTI') {
                    // Is the generated payslip for the same period or tax period as a payslip in the payrun?
                    if ((($generatedPayslips[$i]['taxPeriod']['type'] == $payslipRow['payment_period_code']) &&
                            ($generatedPayslips[$i]['employee']['paymentPeriodEndDay'] == $payslipRow['payment_period_end_day']) &&
                            ($generatedPayslips[$i]['taxPeriod']['taxYear'] == $payslipRow['sars_year']) &&
                            ($generatedPayslips[$i]['taxPeriod']['number'] == $payslipRow['period'])) ||
                        (($generatedPayslips[$i]['fromDate'] == $payslipRow['from_date']) &&
                            ($generatedPayslips[$i]['toDate'] == $payslipRow['to_date']))
                    ) {
                        // The payslip is accounted for, remove it from the array
                        array_splice($generatedPayslips, $i, 1);
                        break;
                    }
                }
            }
        }

        // Add an exception for every required payslip not currently in the payrun
        for ($i = 0; $i < count($generatedPayslips); $i++) {
            $exceptions[] = [
                'description' => 'Missing payslip',
                'payslip' => [
                    'id' =>  null,
                    'fromDate' => $generatedPayslips[$i]['fromDate'],
                    'toDate' => $generatedPayslips[$i]['toDate']
                ],
                'employee' => [
                    'id' => $generatedPayslips[$i]['employee']['id'],
                    'name' => $generatedPayslips[$i]['employee']['name']
                ]
            ];
        }

        echo (json_encode(['ok' => true, 'exceptions' => $exceptions]));
        return true;
    }

    // Function to list payruns
    //
    // Required Parameters
    //  None
    //
    // Optional Parameters
    //  searchString            A string value that is used to filter the result 
    //  limit                   The maximum number of rows to return
    //  offset                  The offeset value of the result
    //  sortOrder               The order in which the result shoud be sorted (ASC or DESC)
    public function getTaxYearList($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [
            'searchString' => '',
            'limit' => null,
            'offset' => null,
            'sortOrder' => 'ASC',
        ];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Optional parameters
            'searchString' => ['type' => Json::TYPE_STRING, 'required' => false, 'nullable' => false],
            'limit' => ['type' => Json::TYPE_INT, 'required' => false, 'nullable' => true],
            'offset' => ['type' => Json::TYPE_INT, 'required' => false, 'nullable' => true],
            'sortOrder' => ['type' => Json::TYPE_STRING, 'required' => false, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $sqlParams = [];

        // Build where clause if a search string was given
        $whereClause = 'WHERE (payruns.processed_on IS NOT NULL) ';
        if (isset($data['searchString']) && $data['searchString'] !== '') {
            $sqlParams[] = $data['searchString'];
            $whereClause = $whereClause . 'AND (CAST(tax_year AS VARCHAR) ILIKE \'%\' || $' . count($sqlParams) . ' || \'%\' ) ';
        }

        // Check that sort order given is valid
        if ($data['sortOrder'] !== 'ASC' && $data['sortOrder'] !== 'DESC') {
            echo (json_encode(['ok' => false, 'error' => 'Invalid sort order specified']));
            return false;
        }

        // Process limit offset
        $limitOffset = '';
        if ($data['limit'] !== null) {
            $sqlParams[] = $data['limit'];
            $limitOffset = $limitOffset . 'LIMIT $' . count($sqlParams) . ' ';
        }

        // Add offset if given
        if ($data['offset'] !== null) {
            $sqlParams[] = $data['offset'];
            $limitOffset = $limitOffset . 'OFFSET $' . count($sqlParams) . ' ';
        }

        // Get the tax years for all the available payruns
        $sqlQuery =
            'SELECT DISTINCT ' .
            'CASE WHEN ' .
            'EXTRACT(MONTH FROM payslips.to_date) > 2 ' .
            'THEN ' .
            'EXTRACT(YEAR FROM payslips.to_date) + 1 ' .
            'ELSE ' .
            'EXTRACT(YEAR FROM payslips.to_date) ' .
            'END AS tax_year ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payruns ON payruns.id = payslips.payrun_id ' .
            $whereClause .
            'ORDER BY ' .
            'tax_year ' . $data['sortOrder'] . ' ' .
            $limitOffset;
        $sqlResult = $db->paramQuery($sqlQuery, $sqlParams);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Create years array
        $taxYears = [];
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            $taxYears[] = [
                'year' => $sqlRow['tax_year']
            ];
        }

        // Are there no tax years to list?
        if (count($taxYears) <= 0) {
            // Get the current year
            $today = new DateTime(date("Y-m-d"));
            $year = $today->format('Y');

            // Are we in the next tax year?
            if ($today->format('m') > 2) {
                $year = $year + 1;
            }

            // Add the tax year
            $taxYears[] = [
                'year' => $year
            ];
        }

        // Send result
        echo (json_encode(['ok' => true, 'taxYears' => $taxYears]));
        return true;
    }


    // Function to list of payments for a given payrun
    //
    // Required Parameters
    //  payrunId                The id of the payrun whose payments to get
    //
    // Optional Parameters
    //  None
    public function getPaymentList($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];

        // Get the payments for the specified payrun
        $sqlQuery =
            'WITH payslip_details AS ( ' .
            'SELECT ' .
            'payslips.id AS payslip_id, ' .
            'payslips.employee_id, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslip_items.payslip_item_type_code, ' .
            'payslip_item_types.payslip_category_code, ' .
            'payslip_items.total, ' .
            'payslip_items.include_in_nett_pay ' .
            'FROM  ' .
            'payslips ' .
            'LEFT JOIN  ' .
            'payslip_items ON payslip_items.payslip_id = payslips.id ' .
            'LEFT JOIN ' .
            'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
            'WHERE ' .
            'payslips.status_code = \'ACTI\' AND ' .
            'payslips.payrun_id = $1 ' .
            '), ' .
            'income_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'INCO\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'deduction_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'DEDU\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'contribution_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'CONT\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'fringe_benefit_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'FBEN\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'included_fringe_benefit_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'FBEN\' AND ' .
            'include_in_nett_pay = true ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'allowance_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'ALLO\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'paye_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_item_type_code = \'2000\' OR  ' .
            'payslip_item_type_code = \'2001\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'employee_uif_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_item_type_code = \'2002\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'employer_uif_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_item_type_code = \'3001\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'sdl_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_item_type_code = \'3002\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            ') ' .
            'SELECT ' .
            'payslips.id AS payslip_id, ' .
            'payslips.to_date AS payslip_end_date, ' .
            'payslips.employee_id, ' .
            'employees.full_names, ' .
            'employees.last_name, ' .
            'employees.alias, ' .
            'employees.id_number, ' .
            'employees.email_address, ' .
            'employees.cell_number, ' .
            'employees.payment_period_code, ' .
            'employees.payment_day, ' .
            'CAST(COALESCE(income_details.total, 0) AS FLOAT) AS total_income, ' .
            'CAST(COALESCE(deduction_details.total, 0) AS FLOAT) AS total_deductions, ' .
            'CAST(COALESCE(contribution_details.total, 0) AS FLOAT) AS total_contributions, ' .
            'CAST(COALESCE(fringe_benefit_details.total, 0) AS FLOAT) AS total_fringe_benefits, ' .
            'CAST(COALESCE(allowance_details.total, 0) AS FLOAT) AS total_allowances, ' .
            'CAST(COALESCE(paye_details.total, 0) AS FLOAT) AS total_paye, ' .
            'CAST(COALESCE(employee_uif_details.total, 0) AS FLOAT) AS total_employee_uif, ' .
            'CAST(COALESCE(employer_uif_details.total, 0) AS FLOAT) AS total_employer_uif, ' .
            'CAST(COALESCE(sdl_details.total, 0) AS FLOAT) AS total_sdl, ' .
            'CAST(COALESCE(income_details.total, 0) - 
                        COALESCE(deduction_details.total, 0) + 
                        COALESCE(allowance_details.total, 0) + 
                        COALESCE(included_fringe_benefit_details.total, 0) 
                        AS FLOAT) AS nett_income ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'income_details ON income_details.payslip_id = payslips.id AND ' .
            'income_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'deduction_details ON deduction_details.payslip_id = payslips.id AND ' .
            'deduction_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'contribution_details ON contribution_details.payslip_id = payslips.id AND ' .
            'contribution_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'fringe_benefit_details ON fringe_benefit_details.payslip_id = payslips.id AND ' .
            'fringe_benefit_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'included_fringe_benefit_details ON included_fringe_benefit_details.payslip_id = payslips.id AND ' .
            'included_fringe_benefit_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'allowance_details ON allowance_details.payslip_id = payslips.id AND ' .
            'allowance_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'paye_details ON paye_details.payslip_id = payslips.id AND ' .
            'paye_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'employee_uif_details ON employee_uif_details.payslip_id = payslips.id AND ' .
            'employee_uif_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'employer_uif_details ON employer_uif_details.payslip_id = payslips.id AND ' .
            'employer_uif_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'sdl_details ON sdl_details.payslip_id = payslips.id AND ' .
            'sdl_details.employee_id = payslips.employee_id ' .
            'WHERE ' .
            'payslips.status_code = \'ACTI\' AND ' .
            'payslips.payrun_id = $1 ' .
            'ORDER BY ' .
            ' employees.alias ASC, payslips.to_date ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            return (['ok' => false, 'error' => 'Database error.']);
        }

        // For every employee in the payrun
        $payments = [];
        $uifTotal = 0.00;
        $payeTotal = 0.00;
        $sdlTotal = 0.00;
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            // Is there nett income to post?
            if ((float)$sqlRow['nett_income'] > 0.009) {
                $payments[] = [
                    'payslipId' => $sqlRow['payslip_id'],
                    'employeeId' => $sqlRow['employee_id'],
                    'employeeAlias' => $sqlRow['alias'],
                    'employeeEmailAddress' => $sqlRow['email_address'],
                    'employeeCellNumber' => $sqlRow['cell_number'],
                    'amount' => $sqlRow['nett_income']
                ];
            }

            // Add UIF, PAYE, and SDL totals
            $uifTotal = $uifTotal + (float)$sqlRow['total_employer_uif'] + (float)$sqlRow['total_employee_uif'];
            $payeTotal = $payeTotal + (float)$sqlRow['total_paye'];
            $sdlTotal = $sdlTotal + (float)$sqlRow['total_sdl'];
        }

        /*
            // NOTE:
            
            // We may want to add the totals at a later time
            
            // Add transactions for UIF total, if any
            if( $uifTotal > 0.009 ) {
                $payments[] = [
                    'amount' => $uifTotal
                ];
            }
                
            // Add transactions for PAYE total
            if( $payeTotal > 0.009 ) {
                $payments[] = [
                    'amount' => $payeTotal
                ];
            }
            
            // Add transactions for SDL total, if any
            if( $sdlTotal > 0.009 ) {
                $payments[] = [
                    'amount' => $sdlTotal
                ];
            }
            */

        // Send result
        echo (json_encode(['ok' => true, 'payments' => $payments]));
        return true;
    }

    // Function to check payments export
    //
    // Required Parameters
    //  payrunId                The id of the payrun whose payments to get
    //  paymentDate             The date of the payment(s)
    //  bankCode                The code of the bank for which the payments should be exported
    //  accountNumber           The account number for the account for which the payments should be exported
    //  branchCode              The branch code of the bank for which the payments should be exported
    //  employeeReference       The reference for the emplpoyee payment
    //  format                  The format of the export CSVF, ACBF, or PAIN
    //  employees               An array of employees whose payments should be exported
    //
    //  employees = [
    //      id,                     The id of the employee
    //      payslipId,              The id of the employee payslip
    //      emailNotify,            Whether a notification should be sent via email (true or false)
    //      notifyEmailAddress,     The email address for email notification
    //      smsNotify,              Whether a notification should be sent via SMS (true or false)
    //      notifyCellNumber        The cell number for SMS notification
    //  ]
    //
    // Optional Parameters
    //  None
    public function checkPaymentsExport($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
            'paymentDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
            'bankCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'accountNumber' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'branchCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'employeeReference' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'format' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'employees' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                    'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                    'payslipId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                    'emailNotify' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false],
                    'notifyEmailAddress' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => true],
                    'smsNotify' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => true],
                    'notifyCellNumber' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => true]
                ]]
            ]]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];

        // Check the following:
        // - paymentDate: Not earlier than today, no more than 356 days into future
        // - accountNumber: Check the account number
        // - format: Is the format supported by the given bank account
        // - For every employee:
        //   - Is the employee part of the specified payrun?
        //   - Does the employee have valid bank account details?
        //   - If email notification should be sent, is the notify email address valid?
        //   - If SMS notification should be sent, is the notify cell number valid?

        // Is the payment date in the past?
        $today = new DateTime(date('Y-m-d'));
        $paymentDate = new DateTime($data['paymentDate']);
        if ($paymentDate < $today) {
            echo (json_encode(['ok' => false, 'error' => 'Payments cannot be dated in the past.']));
            return false;
        }

        // Is the payment date more than 365 days in the future?
        $today->add(new DateInterval('P365D'));
        if ($paymentDate > $today) {
            echo (json_encode(['ok' => false, 'error' => 'Payments cannot be dated more than 365 days in advance.']));
            return false;
        }

        // Load the bank account details
        $sqlQuery =
            'SELECT ' .
            'financial_institutions.code AS financial_institution_code, ' .
            'financial_institutions.name AS financial_institution_name ' .
            'FROM ' .
            'financial_institutions ' .
            'WHERE ' .
            'financial_institutions.code = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$data['bankCode']]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // Was the bank account not found?
        if ($sqlResult->getRowCount() != 1) {
            echo (json_encode(['ok' => false, 'error' => 'The specified bank could not be found.']));
            return false;
        }

        // Check the account number
        $accountNumber = preg_replace('/[^0-9.]+/', '', $data['accountNumber']);
        if ($accountNumber === '') {
            echo (json_encode(['ok' => false, 'error' => 'No valid account number was specified.']));
            return false;
        }

        // Check the branch code
        $branchCode = preg_replace('/[^0-9.]+/', '', $data['branchCode']);
        if (strlen($branchCode) !== 6) {
            echo (json_encode(['ok' => false, 'error' => 'No valid branch code was specified.']));
            return false;
        }

        // Is the format not supported for the specified financial institution?
        $sqlRow = $sqlResult->fetchAssociative();
        if ($data['format'] === 'CSV') {
            if ($sqlRow['financial_institution_code'] !== 'FNBA') {
                echo (json_encode(['ok' => false, 'error' => 'The specified export format is not currently supported.']));
                return false;
            }
        }

        // Get the employee details for the specified payrun
        $sqlQuery =
            'SELECT DISTINCT ' .
            'payslips.employee_id, ' .
            'employees.full_names, ' .
            'employees.last_name, ' .
            'employees.alias, ' .
            'employees.id_number, ' .
            'employees.email_address, ' .
            'employees.cell_number, ' .
            'employees.payment_period_code, ' .
            'employees.payment_day, ' .
            'employee_bank_details.id AS employee_bank_details_id, ' .
            'financial_institutions.code AS financial_institution_code, ' .
            'financial_institutions.name AS financial_institution_name, ' .
            'bank_account_types.code AS bank_account_type_code, ' .
            'bank_account_types.name AS bank_account_type_name, ' .
            'employee_bank_details.account_number, ' .
            'employee_bank_details.branch_code ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'employee_bank_details ON employee_bank_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'financial_institutions ON financial_institutions.code = employee_bank_details.financial_institution_code ' .
            'LEFT JOIN ' .
            'bank_account_types ON bank_account_types.code = employee_bank_details.bank_account_type_code ' .
            'WHERE ' .
            'payslips.status_code = \'ACTI\' AND ' .
            'payslips.payrun_id = $1 ' .
            'ORDER BY ' .
            'payslips.employee_id ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }

        // For every employee in the payrun
        $numEmployeesFound = 0;
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            // For every employee for whom payment should be made
            $employeeFound = false;
            foreach ($data['employees'] as $employee) {
                // For every employee in the payrun
                if ($sqlRow['employee_id'] == $employee['id']) {
                    $employeeFound = true;
                    $numEmployeesFound++;
                    // break;
                }
            }

            // Was the employee NOT found?
            if (!$employeeFound) {
                // Check the next employee
                continue;
            }

            // Check that employee bank details are valid
            if ($sqlRow['employee_bank_details_id'] === null) {
                echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' has no bank details.']));
                return false;
            }

            if ($sqlRow['financial_institution_code'] === null) {
                echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' has no valid bank.']));
                return false;
            }

            if ($sqlRow['bank_account_type_code'] === null) {
                echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' has no valid account type.']));
                return false;
            }

            if (($sqlRow['account_number'] === null) || (trim($sqlRow['account_number']) == '')) {
                echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' has no valid account number.']));
                return false;
            } else {
                if (strlen(preg_replace('/[^0-9.]+/', '', $sqlRow['account_number'])) > 20) {
                    echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' has an invalid account number.']));
                    return false;
                }
            }

            if (($sqlRow['branch_code'] === null) || (trim($sqlRow['branch_code']) == '')) {
                echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' has no valid branch code.']));
                return false;
            } else {
                if (strlen(preg_replace('/[^0-9.]+/', '', $sqlRow['branch_code'])) !== 6) {
                    echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' has an invalid branch code.']));
                    return false;
                }
            }

            // Should a notification email be sent?
            if ($employee['emailNotify']) {
                // Check that the given email address is valid
                if (strlen($employee['notifyEmailAddress']) < 3) {
                    echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' should be notified via email, but no valid email address was specified.']));
                    return false;
                }
            }

            // Should a notification SMS be sent?
            if ($employee['smsNotify']) {
                // Check that the given cell number is valid
                $cellNumber = str_replace('+27', '0', $employee['notifyCellNumber']);
                $cellNumber = preg_replace('/[^0-9.]+/', '', $cellNumber);
                if (strlen($cellNumber) !== 10) {
                    echo (json_encode(['ok' => false, 'error' => 'Employee \'' . $sqlRow['alias'] . '\' should be notified via SMS, but no valid cell number was specified.']));
                    return false;
                }
            }
        }

        // Was the employee NOT found?
        if ($numEmployeesFound !== count($data['employees'])) {
            echo (json_encode(['ok' => false, 'error' => 'One or more of the specified employees are not part of the payrun.']));
            return false;
        }

        // Send result
        echo (json_encode(['ok' => true]));
        return true;
    }

    // Function to export payments
    //
    // Required Parameters
    //  payrunId                The id of the payrun whose payments to get
    //  paymentDate             The date of the payment(s)
    //  bankCode                The code of the bank for which the payments should be exported
    //  accountNumber           The account number for the account for which the payments should be exported
    //  branchCode              The branch code of the bank for which the payments should be exported
    //  employeeReference       The reference for the emplpoyee payment
    //  format                  The format of the export CSVF, ACBF, or PAIN
    //  employees               An array of employees whose payments should be exported
    //
    //  employees = [
    //      id,                     The id of the employee
    //      payslipToDate,          The to date of the paylsip for the employee
    //      emailNotify,            Whether a notification should be sent via email (true or false)
    //      notifyEmailAddress,     The email address for email notification
    //      smsNotify,              Whether a notification should be sent via SMS (true or false)
    //      notifyCellNumber        The cell number for SMS notification
    //  ]
    //
    // Optional Parameters
    //  None
    public function exportPayments($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
            'paymentDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
            'bankCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'accountNumber' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'branchCode' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'employeeReference' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'format' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false],
            'employees' => ['type' => Json::TYPE_ARRAY, 'required' => true, 'nullable' => false, 'rules' => [
                ['type' => Json::TYPE_OBJECT, 'required' => true, 'nullable' => false, 'rules' => [
                    'id' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                    'payslipId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
                    'emailNotify' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false],
                    'notifyEmailAddress' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => true],
                    'smsNotify' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => true],
                    'notifyCellNumber' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => true]
                ]]
            ]]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        $payrunId = $data['payrunId'];
        $companyFinancialInstitutionCode = $data['bankCode'];
        $companyAccountNumber = preg_replace('/[^0-9.]+/', '', $data['accountNumber']);
        if (strlen($companyAccountNumber) < 11) {
            $companyAccountNumber = str_pad($companyAccountNumber, 11, '0', STR_PAD_LEFT);
        } else {
            $companyAccountNumber = substr($companyAccountNumber, 0, 11);
        }
        $companyBranchCode = preg_replace('/[^0-9.]+/', '', $data['branchCode']);
        $employeeReference = $data['employeeReference'];
        $hashTotal = 0;

        // Get the payments for the specified payrun
        $sqlQuery =
            'WITH payslip_details AS ( ' .
            'SELECT ' .
            'payslips.id AS payslip_id, ' .
            'payslips.employee_id, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslip_items.payslip_item_type_code, ' .
            'payslip_item_types.payslip_category_code, ' .
            'payslip_items.total, ' .
            'payslip_items.include_in_nett_pay ' .
            'FROM  ' .
            'payslips ' .
            'LEFT JOIN  ' .
            'payslip_items ON payslip_items.payslip_id = payslips.id ' .
            'LEFT JOIN ' .
            'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
            'WHERE ' .
            'payslips.status_code = \'ACTI\' AND ' .
            'payslips.payrun_id = $1 ' .
            '), ' .
            'income_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'INCO\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'deduction_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'DEDU\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'contribution_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'CONT\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'fringe_benefit_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'FBEN\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'included_fringe_benefit_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'FBEN\' AND ' .
            'include_in_nett_pay = true ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'allowance_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_category_code = \'ALLO\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'paye_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_item_type_code = \'2000\' OR  ' .
            'payslip_item_type_code = \'2001\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'employee_uif_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_item_type_code = \'2002\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'employer_uif_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_item_type_code = \'3001\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            '), ' .
            'sdl_details AS ( ' .
            'SELECT ' .
            'payslip_id, ' .
            'employee_id, ' .
            'SUM(total) AS total ' .
            'FROM ' .
            'payslip_details ' .
            'WHERE ' .
            'payslip_item_type_code = \'3002\' ' .
            'GROUP BY ' .
            'payslip_id, employee_id ' .
            ') ' .
            'SELECT ' .
            'payslips.id AS payslip_id, ' .
            'payslips.to_date AS payslip_end_date, ' .
            'payslips.employee_id, ' .
            'employees.full_names, ' .
            'employees.last_name, ' .
            'employees.alias, ' .
            'employees.id_number, ' .
            'employees.email_address, ' .
            'employees.cell_number, ' .
            'employees.payment_period_code, ' .
            'employees.payment_day, ' .
            'employee_bank_details.id AS employee_bank_details_id, ' .
            'financial_institutions.code AS financial_institution_code, ' .
            'financial_institutions.name AS financial_institution_name, ' .
            'bank_account_types.code AS bank_account_type_code, ' .
            'bank_account_types.name AS bank_account_type_name, ' .
            'employee_bank_details.account_number, ' .
            'employee_bank_details.branch_code, ' .
            'CAST(COALESCE(income_details.total, 0) AS FLOAT) AS total_income, ' .
            'CAST(COALESCE(deduction_details.total, 0) AS FLOAT) AS total_deductions, ' .
            'CAST(COALESCE(contribution_details.total, 0) AS FLOAT) AS total_contributions, ' .
            'CAST(COALESCE(fringe_benefit_details.total, 0) AS FLOAT) AS total_fringe_benefits, ' .
            'CAST(COALESCE(allowance_details.total, 0) AS FLOAT) AS total_allowances, ' .
            'CAST(COALESCE(paye_details.total, 0) AS FLOAT) AS total_paye, ' .
            'CAST(COALESCE(employee_uif_details.total, 0) AS FLOAT) AS total_employee_uif, ' .
            'CAST(COALESCE(employer_uif_details.total, 0) AS FLOAT) AS total_employer_uif, ' .
            'CAST(COALESCE(sdl_details.total, 0) AS FLOAT) AS total_sdl, ' .
            'CAST(COALESCE(income_details.total, 0) - 
                        COALESCE(deduction_details.total, 0) + 
                        COALESCE(allowance_details.total, 0) + 
                        COALESCE(included_fringe_benefit_details.total, 0) 
                        AS FLOAT) AS nett_income ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'employee_bank_details ON employee_bank_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'financial_institutions ON financial_institutions.code = employee_bank_details.financial_institution_code ' .
            'LEFT JOIN ' .
            'bank_account_types ON bank_account_types.code = employee_bank_details.bank_account_type_code ' .
            'LEFT JOIN ' .
            'income_details ON income_details.payslip_id = payslips.id AND ' .
            'income_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'deduction_details ON deduction_details.payslip_id = payslips.id AND ' .
            'deduction_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'contribution_details ON contribution_details.payslip_id = payslips.id AND ' .
            'contribution_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'fringe_benefit_details ON fringe_benefit_details.payslip_id = payslips.id AND ' .
            'fringe_benefit_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'included_fringe_benefit_details ON included_fringe_benefit_details.payslip_id = payslips.id AND ' .
            'included_fringe_benefit_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'allowance_details ON allowance_details.payslip_id = payslips.id AND ' .
            'allowance_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'paye_details ON paye_details.payslip_id = payslips.id AND ' .
            'paye_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'employee_uif_details ON employee_uif_details.payslip_id = payslips.id AND ' .
            'employee_uif_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'employer_uif_details ON employer_uif_details.payslip_id = payslips.id AND ' .
            'employer_uif_details.employee_id = payslips.employee_id ' .
            'LEFT JOIN ' .
            'sdl_details ON sdl_details.payslip_id = payslips.id AND ' .
            'sdl_details.employee_id = payslips.employee_id ' .
            'WHERE ' .
            'payslips.status_code = \'ACTI\' AND ' .
            'payslips.payrun_id = $1 ' .
            'ORDER BY ' .
            ' employees.alias ASC, payslips.to_date ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            return (['ok' => false, 'error' => 'Database error.']);
        }

        // Create the file contents
        $contents = [];
        $sequenceNumber = 0;
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            // For every employee for whom payment should be made
            $exportedEmployeeIds = [];
            foreach ($data['employees'] as $employee) {
                // Was the employee found?
                if ($sqlRow['employee_id'] == $employee['id']) {
                    // // Make certain the employee data has not already been exported
                    // $hasEmployeeBeenExported = false;
                    // for( $i = 0; $i < count($exportedEmployeeIds); $i++ ) {
                    //     if( $exportedEmployeeIds[$i] == $employee['id'] ) {
                    //         $hasEmployeeBeenExported = true;
                    //         break;
                    //     }
                    // }

                    // Skip the employee if it has already been exported
                    if ($sqlRow['payslip_id'] !== $employee['payslipId']) continue;

                    // Remember the id of the employee to be exported
                    $exportedEmployeeIds[] = $employee['id'];

                    // Format the employee account number
                    $employeeAccountNumber =  preg_replace('/[^0-9.]+/', '', $sqlRow['account_number']);

                    // Calculate the hash total
                    $hashTotal = $hashTotal + $employeeAccountNumber;

                    // Set the payment details
                    $recipientName = $sqlRow['alias'];
                    if (strlen($recipientName) > 20) {
                        $recipientName = substr($recipientName, 0, 20);
                    }
                    $recipientAccount = preg_replace('/[^0-9.]+/', '', $sqlRow['account_number']);
                    $recipientAccountType = '0';
                    if ($sqlRow['bank_account_type_code'] === 'CACC') {
                        $recipientAccountType = '1';
                    } else if ($sqlRow['bank_account_type_code'] === 'SACC') {
                        $recipientAccountType = '2';
                    }
                    $recipientBranchCode = preg_replace('/[^0-9.]+/', '', $sqlRow['branch_code']);
                    $amount = $sqlRow['nett_income'];
                    $ownReference = 'Salary ' . $sqlRow['alias'];
                    if (strlen($ownReference) > 20) {
                        $ownReference = substr($ownReference, 0, 20);
                    }

                    // Should a notification email be sent?
                    $emailNotify = '';
                    $notifyEmailAddress = '';
                    $notifyEmailSubject = '';
                    if ($employee['emailNotify']) {
                        $notifyEmailAddress = $employee['notifyEmailAddress'];
                        $notifyEmailSubject = $employeeReference;
                        $emailNotify = 'Yes';
                    }

                    // Should a notification SMS be sent?
                    $smsNotify = '';
                    $notifyCellNumber = '';
                    $notifyCellNumberCode = '';
                    if ($employee['smsNotify']) {
                        $notifyCellNumber = str_replace('+27', '0', $employee['notifyCellNumber']);
                        $notifyCellNumber = preg_replace('/[^0-9.]+/', '', $notifyCellNumber);
                        $notifyCellNumberCode = substr($notifyCellNumber, 0, 3);
                        $notifyCellNumber = substr($notifyCellNumber, -7);
                        $smsNotify = 'Yes';
                    }

                    // Set the contents depending on the bank and export format
                    if (($companyFinancialInstitutionCode === 'FNBA') && ($data['format'] === 'CSVF')) {
                        // Set the CSV contents
                        $contents[] = [
                            $recipientName,
                            $recipientAccount,
                            $recipientAccountType,
                            $recipientBranchCode,
                            $amount,
                            $ownReference,
                            $employeeReference,
                            $emailNotify,
                            $notifyEmailAddress,
                            $notifyEmailSubject,
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            '',
                            $smsNotify,
                            $notifyCellNumberCode,
                            $notifyCellNumber,
                            '',
                            '',
                            ''
                        ];
                        break;
                    } else if ($data['format'] === 'ACBF') {
                        // Update the sequence number
                        $sequenceNumber = $sequenceNumber + 1;

                        // Is it a non-standard account number
                        $nonStandardRecipientAccount = '00000000000000000000';
                        if (strlen($recipientAccount) > 11) {
                            $nonStandardRecipientAccount = str_pad($recipientAccount, 20, '0', STR_PAD_LEFT);
                            $recipientAccount = '00000000000';
                        } else {
                            $recipientAccount = str_pad($recipientAccount, 11, '0', STR_PAD_LEFT);
                        }

                        // Format the amount
                        $amount = (int)($amount * 100);
                        $amount = str_pad($amount, 11, '0', STR_PAD_LEFT);

                        // Format the action date
                        $actionDate = substr(preg_replace('/[^0-9.]+/', '', $data['paymentDate']), -6);

                        // Format the employee reference
                        if (strlen($employeeReference) < 20) {
                            $employeeReference = str_pad($employeeReference, 20, ' ', STR_PAD_RIGHT);
                        } else {
                            $employeeReference = substr($employeeReference, 0, 20);
                        }

                        // Format the recipient name
                        if (strlen($recipientName) < 15) {
                            $recipientName = str_pad($recipientName, 15, ' ', STR_PAD_RIGHT);
                        } else {
                            $recipientName = substr($recipientName, 0, 15);
                        }

                        // Create the ACB record
                        $record = '' .
                            '10' .                                              // Record Identifier (2)
                            $companyBranchCode .                                // User Branch (6)
                            $companyAccountNumber .                             // User Nominated Account Number (11)
                            '0000' .                                            // User Code (4)
                            str_pad($sequenceNumber, 6, '0', STR_PAD_LEFT) .    // User Sequence Number (6)
                            $recipientBranchCode .                              // Homing (Recipient) Branch (6)
                            $recipientAccount .                                 // Homing (Recipient) Account Number (11)
                            $recipientAccountType .                             // Type of Account (1)
                            $amount .                                           // Amount (11)
                            $actionDate .                                       // Action Date [YYMMDD] (6)
                            '00' .                                              // Entry Class (2)
                            '0' .                                               // Tax Code (1)
                            '00' .                                              // Filler (2)
                            '0' .                                               // Filler (1)
                            $employeeReference .                                // To Account Reference (20)
                            str_pad('', 10, '0', STR_PAD_RIGHT) .               // Filler (10)
                            $recipientName .                                    // Homing (Recipient) Account Name (15)
                            str_pad('', 15, '0', STR_PAD_RIGHT) .               // Filler (15)
                            $nonStandardRecipientAccount .                      // Non-Standard Account Number (20)
                            str_pad('', 16, '0', STR_PAD_RIGHT) .               // Filler (16)
                            '00' .                                              // Homing Institution (2)
                            str_pad('', 12, '0', STR_PAD_RIGHT);                // Filler (12)

                        // Save the record
                        $contents[] = $record;
                    }
                }
            }
        }

        // Finalize the hash total
        $hashTotal = str_pad(sprintf("%.0f", ($hashTotal + $companyAccountNumber)), 12, '0', STR_PAD_LEFT);
        $hashTotal = substr($hashTotal, -12);

        // Write the file depending on the bank and export format
        if (($companyFinancialInstitutionCode === 'FNBA') && ($data['format'] === 'CSVF')) {
            // Write out headers 
            $headers = [];
            $headers[] = ["BInSol - U ver 1.00"];
            $headers[] = [$data['paymentDate']];
            $headers[] = [$companyAccountNumber, $hashTotal];
            $headers[] = [
                "RECIPIENT NAME",
                "RECIPIENT ACCOUNT",
                "RECIPIENT ACCOUNT TYPE",
                "BRANCHCODE",
                "AMOUNT",
                "OWN REFERENCE",
                "RECIPIENT REFERENCE",
                "EMAIL 1 NOTIFY",
                "EMAIL 1 ADDRESS",
                "EMAIL 1 SUBJECT",
                "EMAIL 2 NOTIFY",
                "EMAIL 2 ADDRESS",
                "EMAIL 2 SUBJECT",
                "EMAIL 3 NOTIFY",
                "EMAIL 3 ADDRESS",
                "EMAIL 3 SUBJECT",
                "EMAIL 4 NOTIFY",
                "EMAIL 4 ADDRESS",
                "EMAIL 4 SUBJECT",
                "EMAIL 5 NOTIFY",
                "EMAIL 5 ADDRESS",
                "EMAIL 5 SUBJECT",
                "FAX 1 NOTIFY",
                "FAX 1 CODE",
                "FAX 1 NUMBER",
                "FAX 1 SUBJECT",
                "FAX 2 NOTIFY",
                "FAX 2 CODE",
                "FAX 2 NUMBER",
                "FAX 2 SUBJECT",
                "SMS 1 NOTIFY",
                "SMS 1 CODE",
                "SMS 1 NUMBER",
                "SMS 2 NOTIFY",
                "SMS 2 CODE",
                "SMS 2 NUMBER"
            ];

            // Create the writer
            $writer = $this->writeReport(['format' => 'csv'], 'payment_export', $headers);

            // Write the contents
            foreach ($contents as $content) {
                $writer->addRow(WriterEntityFactory::createRowFromArray($content, null));
            }
            $writer->close();
        } else if ($data['format'] === 'ACBF') {
            // Create a random folder in the temp directory
            $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
            $charactersLength = strlen($characters);

            $destDir = '';
            for ($i = 0; $i < 32; $i++) {
                $destDir = $destDir . $characters[rand(0, $charactersLength - 1)];
            }
            $destDir = CONF_TEMP_DIR . $destDir . '/';

            // Does the destination folder not exist?
            if (!file_exists($destDir)) {
                mkdir($destDir, 0777, true);
            }

            // Create a random filename for the bankserv file
            $filename = '';
            for ($i = 0; $i < 32; $i++) {
                $filename = $filename . $characters[rand(0, $charactersLength - 1)];
            }
            $filename = $destDir . $filename . '.ACB';

            $fp = fopen($filename, "w");

            // Write the headers
            fwrite($fp, '02' . str_pad('', 178, '0', STR_PAD_RIGHT) . "\r\n");
            fwrite($fp, '04' . str_pad('', 178, '0', STR_PAD_RIGHT) . "\r\n");

            // Write the records
            for ($i = 0; $i < count($contents); $i++) {
                // Write the byte to the file
                fwrite($fp, $contents[$i] . "\r\n");
            }

            // Create the contra record
            $actionDate = substr(preg_replace('/[^0-9.]+/', '', $data['paymentDate']), -6);
            $contraRecord = '' .
                '12' .                                              // Record Identifier (2)
                $companyBranchCode .                                // User Branch (6)
                $companyAccountNumber .                             // User Nominated Account Number (11)
                str_pad('', 39, '0', STR_PAD_RIGHT) .               // Filler (39)
                $actionDate .                                       // Action Date [YYMMDD] (6)
                str_pad('', 116, '0', STR_PAD_RIGHT);               // Filler (116)

            // Write the contra record
            fwrite($fp, $contraRecord . "\r\n");

            // Create the user trailer
            $trailer =  '' .
                '92' .                                              // Record Identifier (2)
                str_pad('', 70, '0', STR_PAD_RIGHT) .               // Filler (70)
                $hashTotal .                                        // Hash Total (12)
                str_pad('', 96, '0', STR_PAD_RIGHT);                // Filler (96)

            // Write the user trailer
            fwrite($fp, $trailer . "\r\n");

            // Create the trailer
            $trailer =  '' .
                '94' .                                              // Record Identifier (2)
                str_pad('', 178, '0', STR_PAD_RIGHT);               // Filler (178)

            // Write the trailer
            fwrite($fp, $trailer . "\r\n");
            fclose($fp);
            clearstatcache();

            // Send the file back to the client
            header('Content-Length: ' . filesize($filename));
            header('Content-Type: text/plain');
            header('Cache-Control: cache, max-age=31536000');
            header('Content-Disposition: attachment; filename=' . 'PAYMENTS_' . date('Ymd') . '.ACB');
            header('Expires: ' . date('D, d M Y H:i:s \G\M\T', time() + 31536000));
            header('Pragma: cache');
            header('Last-Modified: ' . date('D, d M Y H:i:s \G\M\T', filemtime($filename)));
            readfile($filename);

            // Delete the file
            unlink($filename);

            // Delete the temp folder
            rmdir($destDir);
        }

        return true;
    }
    // Function to get the compensation fund earnings cap
    //
    // Required Parameters
    //  None
    //
    // Optional Parameters
    //  None
    public function getCompensationFundEarningCap($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [
            'taxYear' => null
        ];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'taxYear' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]

            // Optional parameters
            // ...
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        // Get the compensation fund earnings cap (per employee per year)
        $earningsCap = \PayslipUtil\getCompensationFundEarningCap(new DateTime(($data['taxYear'] - 1) . '-03-01'));

        echo (json_encode(['ok' => true, 'earningsCap' => $earningsCap]));
        return true;
    }

    // Returns the documented Spendl payslip API responses during frontend development.
    public function testApiResponse($data, $user, $db)
    {
        header('Content-Type: application/json');

        echo (json_encode([
            'ok' => true,
            'responses' => [
                [
                    'code' => 201,
                    'type' => 'created',
                    'when' => 'A new payslip was created. Spendl returns the payslip ID, user ID and awaiting_document status.'
                ],
                [
                    'code' => 200,
                    'type' => 'replay',
                    'when' => 'The same idempotency key and payload were submitted again, so Spendl returned the original result.'
                ],
                [
                    'code' => 404,
                    'type' => 'USER_NOT_FOUND',
                    'when' => 'No Spendl user was found for the tenant with the supplied email address.'
                ],
                [
                    'code' => 409,
                    'type' => 'IDENTITY_MISMATCH',
                    'when' => 'The email belongs to a Spendl user whose ID number does not match the supplied ID number.'
                ],
                [
                    'code' => 409,
                    'type' => 'IDEMPOTENCY_KEY_REUSED',
                    'when' => 'The idempotency key was previously used with a different request body.'
                ],
                [
                    'code' => 422,
                    'type' => 'VALIDATION_ERROR',
                    'when' => 'Required fields are missing or malformed, or the payslip totals do not reconcile.'
                ],
                [
                    'code' => 422,
                    'type' => 'IDEMPOTENCY_KEY_MISMATCH / MISSING_IDEMPOTENCY_KEY',
                    'when' => 'The body and header idempotency keys differ, or the required idempotency key was not supplied.'
                ],
                [
                    'code' => 401,
                    'type' => 'INVALID_TOKEN',
                    'when' => 'The access token is invalid or expired and must be replaced before retrying.'
                ]
            ]
        ]));
        return true;
    }

    // Public endpoint used by the send_transactions_to_payaccsys_payments_panel - validates request and payrun
    // Returns a preview of the transactions batch for a processed payrun.
    //
    // Required Parameters
    // payrunId    The processed payrun to preview
    public function getPaymentsBatchPreview($data, $user, $db)
    {
        header('Content-Type: application/json');

        $defaults = [];
        Json::copy($defaults, $data);

        $payrunId = $data['payrunId'];

        $validationResult = Json::validate($data, [
            'payrunId' => [
                'type' => Json::TYPE_INT,
                'required' => true,
                'nullable' => false
            ]
        ]);

        if ($validationResult !== true) {
            echo json_encode([
                'ok' => false,
                'error' => $validationResult
            ]);
            return false;
        }

        if (!isset($user['companyId']) || $user['companyId'] === null) {
            echo json_encode([
                'ok' => false,
                'error' => 'No company is selected.'
            ]);
            return false;
        }

        $batchResult = $this->buildPaymentsBatch($data['payrunId'], $user, $db);

        if ($batchResult['ok'] !== true) {
            echo json_encode($batchResult);
            return false;
        }

        /*
        * the amount in Cents (amountCents) is necessary for internal calculations but is not part of the panel or external API data, so remove it from the public response.
        * hasBankDetails is also not required for the panel or external API data, so remove it from the public response.
        */
        foreach ($batchResult['batch']['transactions'] as &$transaction) {
            unset($transaction['amountCents']);
            unset($transaction['hasBankDetails']);
        }
        //Remove the reference to the original array to avoid accidental modifications after the loop.
        unset($transaction);

        echo json_encode($batchResult);

        return true;
    }

    // Build and send the selected payrun's nett pay and employee's banking details to the Payments Integrated API.
    //
    // Required Parameters
    // payrunId        The selected, processed payrun of which employees must be paid through the external API
    //
    // Returns one response result per employee for display in the frontend grid.
    public function paymentsIntegratedApiCaller($data, $user, $db)
    {
        header('Content-Type: application/json');

        # Validates the provided payrunId.
        $defaults = [];
        Json::copy($defaults, $data);
        $validationResult = Json::validate($data, [
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false],
            'batchDescription' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => false],
            'paymentDate' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => false],
            'paymentReference' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => false],
            'paymentOption' => ['type' => Json::TYPE_STRING, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        # Checks if a company exists.
        if (!isset($user['companyId']) || $user['companyId'] === null) {
            echo (json_encode(['ok' => false, 'error' => 'No company is selected.']));
            return false;
        }

        $payrunId = (int)$data['payrunId'];

        $batchSettings = [
            'batchDescription' => trim((string)$data['batchDescription']),
            'paymentDate' => trim((string)$data['paymentDate']),
            'paymentReference' => trim((string)$data['paymentReference']),
            'paymentOption' => strtoupper(trim((string)$data['paymentOption']))
        ];

        if ($batchSettings['batchDescription'] === '') {
            echo (json_encode(['ok' => false, 'error' => 'A batch description is required.']));
            return false;
        }

        if ($batchSettings['paymentDate'] === '') {
            echo (json_encode(['ok' => false, 'error' => 'A payment date is required.']));
            return false;
        }

        //Parse date into correct format
        $paymentDate = DateTime::createFromFormat('!Y-m-d', $batchSettings['paymentDate']);
        // Check if parsed date is valid
        $paymentDateErrors = DateTime::getLastErrors();

        $paymentDateIsInvalid = $paymentDate === false || ($paymentDateErrors !== false && ($paymentDateErrors['warning_count'] > 0 || $paymentDateErrors['error_count'] > 0)) 
        || ($paymentDate !== false && $paymentDate->format('Y-m-d') !== $batchSettings['paymentDate']);

        if ($paymentDateIsInvalid) {
            echo json_encode([
                'ok' => false,
                'error' => 'The payment date must be a valid date in YYYY-MM-DD format.'
            ]);
            return false;
        }

        if ($batchSettings['paymentReference'] === '') {
            echo (json_encode(['ok' => false, 'error' => 'A payment reference is required.']));
            return false;
        }

        if (!in_array($batchSettings['paymentOption'], ['RTC', 'SAMEDAY', 'STANDARD'], true)) {
            echo (json_encode(['ok' => false, 'error' => 'The selected payment option is invalid.']));
            return false;
        }

        # Calls the method to build the JSON payments integrated payloads.
        $payloadResult = $this->buildPaymentsIntegratedPayloads($payrunId, $batchSettings, $user, $db);
        if ($payloadResult['ok'] !== true) {
            echo json_encode($payloadResult);
            return false;
        }

        # Check that there is at least one payment
        if (!isset($payloadResult['payments']) || !is_array($payloadResult['payments']) || count($payloadResult['payments']) === 0) {
            echo json_encode([
                'ok' => false,
                'error' => 'No payments are available for this payrun.'
            ]);
            return false;
        }

        # Validate batchDescription
        if (!isset($payloadResult['batchDescription']) || trim((string)$payloadResult['batchDescription']) === '') {
            echo json_encode([
                'ok' => false,
                'error' => 'A batch description is required.'
            ]);
            return false;
        }

        # Loads payments integrated API information(api_url, api_key, api_secrets).
        $paymentsIntegratedConfiguration = $this->getPaymentsIntegratedApiConfiguration();
        if ($paymentsIntegratedConfiguration['ok'] !== true) {
            echo (json_encode($paymentsIntegratedConfiguration));
            return false;
        }

        # Creates a JWT token for the payments integrated API call.
        $jwtResult = $this->createPaymentsIntegratedJwt($paymentsIntegratedConfiguration);
        if ($jwtResult['ok'] !== true) {
            echo json_encode($jwtResult);
            return false;
        }

        $submissionResult = $this->createPaymentsIntegratedSubmission($payrunId, $batchSettings, $payloadResult, $db);

        if ($submissionResult['ok'] !== true) {
            echo json_encode($submissionResult);
            return false;
        }

        $batchId = (int)$submissionResult['batchId'];

        $payloadResult['paymentContexts'] = $submissionResult['paymentContexts'];

        $requestPayload = [
            'token' => $jwtResult['token'],
            'batchDescription' => $payloadResult['batchDescription'],
            'payments' => $payloadResult['payments']
        ];

        # Send HTTP POST request and receive response
        $requestResult = $this->sendPaymentsIntegratedRequest($paymentsIntegratedConfiguration['paymentsIntegratedUrl'], $requestPayload);

        $responseResult = $this->formatPaymentsIntegratedResponse($requestResult, $jwtResult, $payloadResult);

        if ($responseResult['ok'] === true) {
            $persistenceResult = $this->persistPaymentsIntegratedResponse($batchId, $payloadResult, $responseResult, $db);

            $responseResult['persistence'] = $persistenceResult;

            if ($persistenceResult['ok'] !== true) {

                // A valid provider response was received, but the results could not be saved locally.
                $responseResult['ok'] = false;
                $responseResult['providerResponseReceived'] = true;
                $responseResult['errorType'] = 'PERSISTENCE_ERROR';
                $responseResult['error'] =
                    'The provider response was received, but its payment results ' .
                    'could not be saved locally. ' .
                    $persistenceResult['error'];
            }
        }
        echo json_encode($responseResult);

        return $responseResult['ok'] === true;
    }


    //
    // PRIVATE FUNTIONS
    //

    // Function to load a payslip form the database and convert it to an object
    //
    // @param $payslipId                The id of the payslip to convert to an object
    //
    // Returns
    //  [
    //      'fromDate',                 // The payslip from date
    //      'toDate',                   // The payslip to date
    //      'employee' => [
    //          'id',                   // The employee id
    //          'age',                  // The employee age
    //          'paymentPeriodEndDay'   // The employee payment day
    //      ],
    //      'taxPeriod' => [
    //          'type',                 // The tax period type
    //          'number',               // The tax period number
    //          'taxYear'               // The tax period year
    //      ],
    //      'items' => [
    //          'id',                   // The payslip item id
    //          'type' => [
    //              'code',             // The payslip item type code
    //              'unitCode'          // The payslip item type unit code
    //          ],
    //          'category' => [
    //              'code'              // The payslip item category code
    //          ],
    //          'description',          // The payslip item description
    //          'accrualDate',          // The payslip item accrual date
    //          'autoCalculate',        // Whether the payslip item should be calculated automatically
    //          'units',                // The payslip item units
    //          'rate',                 // The payslip item rate
    //          'amount',               // The payslip item amount
    //          'includeInNettPay'      // Whether the amount should be included in nett pay
    //      ]
    //  ]
    private function payslipToObject($db, $payslipId)
    {
        // Get the payslip details
        $payslipQuery =
            'SELECT DISTINCT ' .
            'payslips.id, ' .
            'payslips.period, ' .
            'payslips.sars_year, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.status_code, ' .
            'payslip_status_codes.name AS status_name, ' .
            'payslips.payment_period_code, ' .
            'payslips.payment_period_end_day, ' .
            'payslips.paye_bonus_calculation_type_code, ' .
            'payslips.employee_id, ' .
            'employees.alias AS employee_name, ' .
            'EXTRACT(YEAR FROM age(payslips.to_date, employees.date_of_birth)) AS employee_age, ' .
            'employees.employment_start_date, ' .
            'employees.employment_end_date, ' .
            'employees.email_address ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payslip_status_codes ON payslip_status_codes.code = payslips.status_code ' .
            'LEFT JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .
            'WHERE ' .
            'payslips.id = $1;';
        $payslipResult = $db->paramQuery($payslipQuery, [
            $payslipId
        ]);
        if (!$payslipResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        if ($payslipResult->getRowCount() !== 1) {
            return ['ok' => false, 'error' => 'Payslip not found.'];
        }

        $payslipRow = $payslipResult->fetchAssociative();

        // Set the payslip details
        $payslip = [
            'id' => $payslipRow['id'],
            'statusCode' => $payslipRow['status_code'],
            'statusName' => $payslipRow['status_name'],
            'employee' => [
                'id' => $payslipRow['employee_id'],
                'name' => $payslipRow['employee_name'],
                'age' => $payslipRow['employee_age'],
                'paymentPeriodEndDay' => $payslipRow['payment_period_end_day'],
                'emailAddress' => $payslipRow['email_address']
            ],
            'taxPeriod' => [
                'type' => $payslipRow['payment_period_code'],
                'number' => $payslipRow['period'],
                'taxYear' => $payslipRow['sars_year']
            ],
            'payeBonusCalculationTypeCode' => $payslipRow['paye_bonus_calculation_type_code'],
            'fromDate' => $payslipRow['from_date'],
            'toDate' => $payslipRow['to_date'],
            'items' => []
        ];

        // Get all the items for the specified payslip
        $itemQuery =
            'SELECT DISTINCT ' .
            'payslip_items.id, ' .
            'payslip_items.payslip_item_type_code, ' .
            'payslip_item_types.payslip_item_unit_code, ' .
            'payslip_item_types.payslip_category_code, ' .
            'payslip_items.description, ' .
            'payslip_items.accrual_date, ' .
            'payslip_items.auto_calculate, ' .
            'payslip_items.units, ' .
            'payslip_items.rate, ' .
            'payslip_items.total, ' .
            'payslip_items.include_in_nett_pay, ' .
            'payslip_items.provident_fund_id, ' .
            'payslip_categories AS payslip_category_name, ' .
            'payslip_categories.code, ' .
            'array_position(ARRAY[\'INCO\',\'DEDU\',\'CONT\',\'FBEN\',\'ALLO\'], payslip_categories.code::text) AS custom_sort ' .
            'FROM ' .
            'payslip_items ' .
            'LEFT JOIN ' .
            'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
            'LEFT JOIN ' .
            'payslip_categories ON payslip_item_types.payslip_category_code = payslip_categories.code ' .
            'WHERE ' .
            'payslip_items.payslip_id = $1 ' .
            'ORDER BY ' .
            'custom_sort, payslip_items.payslip_item_type_code ASC, payslip_items.description ASC;';
        $itemResult = $db->paramQuery($itemQuery, [
            $payslipRow['id']
        ]);
        if (!$itemResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        $items = [];
        while ($itemRow = $itemResult->fetchAssociative()) {
            $providentFundId = $itemRow['provident_fund_id'];
            $employeeAmount = null;
            $employerAmount = null;
            $rfiItems = [];

            // Get the provident fund details
            if ($providentFundId !== null) {
                // Load the provident fund details
                $providentFundSqlQuery =
                    'SELECT ' .
                    'provident_funds.name, ' .
                    'provident_funds.provident_fund_calculation_type_code, ' .
                    'provident_funds.employee_amount, ' .
                    'provident_funds.employer_amount, ' .
                    'provident_funds.category_factor, ' .
                    'provident_funds.is_active ' .
                    'FROM ' .
                    'provident_funds ' .
                    'WHERE ' .
                    'provident_funds.id = $1 ' .
                    'ORDER BY ' .
                    'provident_funds.name ASC;';
                $providentFundSqlResult = $db->paramQuery($providentFundSqlQuery, [$providentFundId]);
                if (!$providentFundSqlResult->isValid()) {
                    return ['ok' => false, 'error' => 'Database error.'];
                }

                $providentFundSqlRow = $providentFundSqlResult->fetchAssociative();

                $employeeAmount = doubleval($providentFundSqlRow['employee_amount']);
                $employerAmount = doubleval($providentFundSqlRow['employer_amount']);

                // Is the provident fund calculation based on retirement fund income items?
                if ($providentFundSqlRow['provident_fund_calculation_type_code'] === 'PRFI') {
                    // Get all the relevant retirement fund income items
                    $rfiItemSqlQuery =
                        'SELECT ' .
                        'payslip_config_items.payslip_item_type_code, ' .
                        'employee_rfi_items.percentage ' .
                        'FROM ' .
                        'payslip_config_items ' .
                        'LEFT JOIN ' .
                        'employee_rfi_items ON employee_rfi_items.payslip_config_item_id = payslip_config_items.id AND ' .
                        'employee_rfi_items.provident_fund_id = $1 ' .
                        'WHERE ' .
                        'employee_rfi_items.id IS NOT NULL AND ' .
                        'payslip_config_items.employee_id = $2;';
                    $rfiItemSqlResult = $db->paramQuery($rfiItemSqlQuery, [$providentFundId, $payslipRow['employee_id']]);
                    if (!$rfiItemSqlResult->isValid()) {
                        return ['ok' => false, 'error' => 'Database error.'];
                    }

                    while ($rfiItemSqlRow = $rfiItemSqlResult->fetchAssociative()) {
                        $rfiItems[] = [
                            'payslipItemTypeCode'  => $rfiItemSqlRow['payslip_item_type_code'],
                            'percentage' => $rfiItemSqlRow['percentage']
                        ];
                    }
                }
            }

            // Add the payslip items
            $units = $itemRow['units'];
            if ($units !== null) $units = doubleval($units);

            $rate = $itemRow['rate'];
            if ($rate !== null) $rate = doubleval($rate);

            $amount = $itemRow['total'];
            if ($amount !== null) $amount = doubleval($amount);

            $items[] = [
                'id' => $itemRow['id'],
                'type' => [
                    'code' => $itemRow['payslip_item_type_code'],
                    'unitCode' => $itemRow['payslip_item_unit_code'],
                ],
                'category' => [
                    'code' => $itemRow['payslip_category_code'],
                    'name' => $itemRow['payslip_category_name']
                ],
                'providentFund' => [
                    'id' => $itemRow['provident_fund_id'],
                    'employeeAmount' => $employeeAmount,
                    'employerAmount' => $employerAmount,
                    'rfiItems' => $rfiItems
                ],
                'loan' => [
                    'id' => null
                ],
                'description' => $itemRow['description'],
                'accrualDate' => $itemRow['accrual_date'],
                'autoCalculate' => $itemRow['auto_calculate'],
                'units' => $units,
                'rate' => $rate,
                'amount' => $amount,
                'includeInNettPay' => $itemRow['include_in_nett_pay']
            ];
        }

        // Add the payslip items to the payslip
        $payslip['items'] = $items;

        // Resturn the result
        return (['ok' => true, 'payslip' => $payslip]);
    }

    // Required Parameters
    //  payeCalculationTypeCode         The PAYE calculation method ('PERI' for periodic, 'AVER' for tax averaging)
    //  payeBonusCalculationTypeCode    The PAYE bonus calculation method ('ACCU' for accurate, 'STAN' for standard)
    //  payslips                        An array of payslips
    //
    //  [
    //      'fromDate',                 // The payslip from date
    //      'toDate',                   // The payslip to date
    //      'employee' => [
    //          'id',                   // The employee id
    //          'age',                  // The employee age
    //          'paymentPeriodEndDay'   // The employee payment day
    //      ],
    //      'taxPeriod' => [
    //          'type',                 // The tax period type
    //          'number',               // The tax period number
    //          'taxYear'               // The tax period year
    //      ],
    //      'items' => [
    //          'id',                   // The payslip item id
    //          'type' => [
    //              'code',             // The payslip item type code
    //              'unitCode'          // The payslip item type unit code
    //          ],
    //          'category' => [
    //              'code'              // The payslip item category code
    //          ],
    //          'description',          // The payslip item description
    //          'accrualDate',          // The payslip item accrual date
    //          'autoCalculate',        // Whether the payslip item should be calculated automatically
    //          'units',                // The payslip item units
    //          'rate',                 // The payslip item rate
    //          'amount',               // The payslip item amount
    //          'includeInNettPay'      // Whether the amount should be included in nett pay
    //      ]
    //  ]
    //
    // Optional Parameters
    //  None
    private function recalculatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $payslips)
    {
        // Make certain all payslips are sorted by to date
        array_multisort(
            array_column($payslips, 'toDate'),
            SORT_ASC,
            SORT_STRING | SORT_FLAG_CASE,
            $payslips
        );

        // Calculate financial year seperately
        // ...

        // For every payslip
        for ($i = 0; $i < count($payslips); $i++) {
            // Set the PAYE bonus calculation type code
            $payslips[$i]['payeBonusCalculationTypeCode'] = $payeBonusCalculationTypeCode;

            // Calculate the payslip values
            \PayslipUtil\calculatePayslipItems($payslips[$i]);

            // Should the tax averaging method be used?
            if ($payeCalculationTypeCode === 'AVER') {
                // Calculate the average tax payment for the given month
                $result = $this->calculateAverageTaxPayment($db, $payslips[$i]['employee']['id'], $payslips[$i]['toDate'], $payslips, $payeBonusCalculationTypeCode);
                if ($result['ok'] !== true) {
                    return ['ok' => false, 'error' => $result['error']];
                }

                $payeAmount = null;
                if ($result['payment'] !== null) {
                    $payeAmount = doubleval($result['payment']);
                }

                // Was the final tax payment found?
                // if( (doubleval($result['payment']) > 0.999) || (doubleval($result['payment']) < -0.999) ) {
                if ($payeAmount !== null) {
                    // Get the payslip index
                    // $payslipIndex = count($payslips) - 1;

                    // Find the index of the PAYE correction item
                    $payeIndex = null;
                    for ($j = 0; $j < count($payslips[$i]['items']); $j++) {
                        if (($payslips[$i]['items'][$j]['type']['code'] === '2000') && ($payslips[$i]['items'][$j]['autoCalculate'] == true)) {
                            $payeIndex = $j;
                            break;
                        }
                    }

                    // Was the PAYE correction index found?
                    if ($payeIndex !== null) {
                        // Replace the value of the PAYE item
                        $payslips[$i]['items'][$payeIndex]['amount'] = $payeAmount;
                    }
                }
            }

            // Calculate the number of pay periods in the tax year
            $numPeriods = 0;
            if ($payslips[$i]['taxPeriod']['type'] === 'MONT') {
                $numPeriods = 12;
            } else if ($payslips[$i]['taxPeriod']['type'] === 'TWMO') {
                $numPeriods = 24;
            } else if ($payslips[$i]['taxPeriod']['type'] === 'WEEK') {
                // Get the payslip end date
                $taxYearEnd = new DateTime($payslips[$i]['toDate']);

                // Is the payslip end date after the close of the tax year?
                if (intval($taxYearEnd->format('n')) >= 3) {
                    $taxYearEnd->modify('+1 year');
                }

                // Set the end of the tax year
                $taxYearEnd->setDate(intval($taxYearEnd->format('Y')), 3, 1);
                $taxYearEnd->modify('-1 day');

                // Get the number of payment periods in the specified tax year
                $numPeriods = \PayslipUtil\getWeeklyPayslipPeriod($taxYearEnd, new DateTime($payslips[$i]['toDate']), $payslips[$i]['employee']['paymentPeriodEndDay']);
                // $numPeriods = 52;
            } else if ($payslips[$i]['taxPeriod']['type'] === 'BWEE') {
                // Get the payslip end date
                $taxYearEnd = new DateTime($payslips[$i]['toDate']);

                // Is the payslip end date after the close of the tax year?
                if (intval($taxYearEnd->format('n')) >= 3) {
                    $taxYearEnd->modify('+1 year');
                }

                // Set the end of the tax year
                $taxYearEnd->setDate(intval($taxYearEnd->format('Y')), 3, 1);
                $taxYearEnd->modify('-1 day');

                // // Get the number of payment periods in the specified tax year
                $numPeriods = \PayslipUtil\getBiWeeklyPayslipPeriod($taxYearEnd, new DateTime($payslips[$i]['toDate']), $payslips[$i]['employee']['paymentPeriodEndDay']);
                // $numPeriods = 26;
            }

            // Is it the final payment period of the tax year?
            if ($payslips[$i]['taxPeriod']['number'] == $numPeriods) {
                // Calculate the final tax payment
                $result = $this->calculateTaxCorrection($db, $payslips[$i]['employee']['id'], $payslips[$i]['taxPeriod']['taxYear'], $payslips, $payeBonusCalculationTypeCode);
                if ($result['ok'] !== true) {
                    return ['ok' => false, 'error' => $result['error']];
                }

                $correctionAmount = null;
                if ($result['payment'] !== null) {
                    $correctionAmount = doubleval($result['payment']);
                }

                // Was the final tax payment found?
                if (($correctionAmount !== null) /* && ((doubleval($result['payment']) > 0.999) || (doubleval($result['payment']) < -0.999)) */) {
                    // Get the payslip index
                    // $payslipIndex = count($payslips) - 1;

                    // Find the index of the PAYE item
                    $payeIndex = null;
                    for ($j = 0; $j < count($payslips[$i]['items']); $j++) {
                        if (($payslips[$i]['items'][$j]['type']['code'] === '2000') && ($payslips[$i]['items'][$j]['autoCalculate'] == true)) {
                            $payeIndex = $j;
                            break;
                        }
                    }

                    // Was the PAYE index found?
                    if ($payeIndex !== null) {
                        // Adjust the value of the correction, if necesarry
                        $payeAmount = doubleval($payslips[$i]['items'][$payeIndex]['amount']);
                        // if( ($payeAmount + $correctionAmount) <= 0.00 ) {
                        //     $correctionAmount = (0.00 - $payeAmount);
                        // }
                    }

                    // Find the index of the PAYE correction item
                    $payeIndex = null;
                    for ($j = 0; $j < count($payslips[$i]['items']); $j++) {
                        if (($payslips[$i]['items'][$j]['type']['code'] === '2001') && ($payslips[$i]['items'][$j]['autoCalculate'] == true)) {
                            $payeIndex = $j;
                            break;
                        }
                    }

                    // Was the PAYE correction index found?
                    if ($payeIndex !== null) {
                        // Replace the value of the PAYE Correction item
                        $payslips[$i]['items'][$payeIndex]['amount'] = $correctionAmount;
                    } else {
                        // Add the PAYE Correction item
                        $payslips[$i]['items'][] = [
                            'id' => null,
                            'type' => [
                                'code' => '2001',
                                'unitCode' => 'FIXE'
                            ],
                            'category' => [
                                'code' => 'DEDU'
                            ],
                            'providentFund' => [
                                'id' => null,
                                'employeeAmount' => null,
                                'employerAmount' => null,
                                'rfiItems' => []
                            ],
                            'loan' => [
                                'id' => null
                            ],
                            'description' => 'PAYE Correction',
                            'autoCalculate' => true,
                            'units' => null,
                            'rate' => null,
                            'amount' => $correctionAmount,
                            'includeInNettPay' => false
                        ];
                    }
                }
            }
        }

        return (['ok' => true, 'payslips' => $payslips]);
    }

    // Function to generate all the payslips for a specified payrun
    // 
    //  payrunId                        The id of the payrun to generate payslips for
    //  payeCalculationTypeCode         The PAYE calculation method ('PERI' for periodic, 'AVER' for tax averaging)
    //  payeBonusCalculationTypeCode    The PAYE bonus calculation method ('ACCU' for accurate, 'STAN' for standard)
    //  startDate                       A DateTime object detailing the start date of the payrun
    //  endDate                         A DateTime object detailing the end date of the payrun
    // 
    // Returns
    //  [
    //      'fromDate',                 // The payslip from date
    //      'toDate',                   // The payslip to date
    //      'employee' => [
    //          'id',                   // The employee id
    //          'age',                  // The employee age
    //          'paymentPeriodEndDay'            // The employee payment day
    //      ],
    //      'taxPeriod' => [
    //          'type',                 // The tax period type
    //          'number',               // The tax period number
    //          'taxYear'               // The tax period year
    //      ],
    //      'items' => [
    //          'id',                   // The payslip item id
    //          'type' => [
    //              'code',             // The payslip item type code
    //              'unitCode'          // The payslip item type unit code
    //          ],
    //          'category' => [
    //              'code'              // The payslip item category code
    //          ],
    //          'description',          // The payslip item description
    //          'accrualDate',          // The payslip item accrual date
    //          'autoCalculate',        // Whether the payslip item should be calculated automatically
    //          'units',                // The payslip item units
    //          'rate',                 // The payslip item rate
    //          'amount',               // The payslip item amount
    //          'includeInNettPay'      // Whether the amount should be included in nett pay
    //      ]
    //  ]
    private function generatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $startDate, $endDate, $departmentId, $currentPayrunId)
    {
        # Stores generated payslips.
        $payslips = [];

        # Sets up the sql parameters.
        $sqlParams = [];
        $sqlParams[] = $startDate->format('Y-m-d');
        $sqlParams[] = $endDate->format('Y-m-d');

        # Checks if a department was specified.
        $departmentFilter = '';
        if ($departmentId !== null) {
            $sqlParams[] = $departmentId;
            $departmentFilter = ' AND (employees.department_id = $3) ';
        }

        # Executes the query that loads all active employees for the period.
        $sqlQuery =
            'SELECT ' .
            'id, ' .
            'alias, ' .
            'EXTRACT(YEAR FROM age($2, employees.date_of_birth)) AS employee_age, ' .
            'payment_period_code, ' .
            'payment_period_end_day, ' .
            'bwee_custom_pped, ' .
            'first_period_start, ' .
            'first_period_end, ' .
            'first_period_payment_day, ' .
            'second_period_start, ' .
            'second_period_end, ' .
            'second_period_payment_day, ' .
            'employment_start_date, ' .
            'employment_end_date ' .
            'FROM ' .
            'employees ' .
            'WHERE ' .  //emp_end_date > $2 -> dan sal nie laaste salarisstrokie van 'n persoon weggooi nie. 
            '( (employment_end_date >= $1 OR employment_end_date IS NULL) AND employment_start_date <= $2 ) ' .
            $departmentFilter .
            'ORDER BY ' .
            'alias ASC;';

        $sqlResult = $db->paramQuery($sqlQuery, $sqlParams);
        if (!$sqlResult->isValid()) {
            return (['ok' => false, 'error' => 'Database error.']);
        }

        # Checks if any employees were found.
        if ($sqlResult->getRowCount() == 0) {
            return (['ok' => true, 'payslips' => $payslips]);
        }

        # Creates an array in which all of the found employees are stored.
        $employees = [];
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            $employees[] = [
                'id' => $sqlRow['id'],
                'name' => $sqlRow['alias'],
                'age' => $sqlRow['employee_age'],
                'paymentPeriod' => $sqlRow['payment_period_code'],
                'paymentPeriodEndDay' => $sqlRow['payment_period_end_day'],
                'bweeCustompped' => $sqlRow['bwee_custom_pped'],
                'bweeAnchorDate' => $sqlRow['bwee_custom_pped'] !== null ? $sqlRow['bwee_custom_pped'] : $sqlRow['employment_start_date'],
                'firstPeriodStart' => $sqlRow['first_period_start'] === null ? null : (int)$sqlRow['first_period_start'],
                'firstPeriodEnd' => $sqlRow['first_period_end'] === null ? null : (int)$sqlRow['first_period_end'],
                'firstPeriodPaymentDay' => $sqlRow['first_period_payment_day'] === null ? null : (int)$sqlRow['first_period_payment_day'],
                'secondPeriodStart' => $sqlRow['second_period_start'] === null ? null : (int)$sqlRow['second_period_start'],
                'secondPeriodEnd' => $sqlRow['second_period_end'] === null ? null : (int)$sqlRow['second_period_end'],
                'secondPeriodPaymentDay' => $sqlRow['second_period_payment_day'] === null ? null : (int)$sqlRow['second_period_payment_day'],
                'employmentStart' => $sqlRow['employment_start_date'],
                'employmentEnd' => $sqlRow['employment_end_date'],
                'payslips' => []
            ];
        }

        # Loops through each employe and builds for them each payslip for this period.
        for ($i = 0; $i < count($employees); $i++) {

            # Sets the default vaulues for certian variables.
            $loanId = null;
            $numLoanPaymentsMade = 0;
            $totalLoanCapitalPaid = 0.00;
            $employmentStartDate = new DateTime($employees[$i]['employmentStart']);
            $employmentEndDate = null;
            if ($employees[$i]['employmentEnd'] !== null) $employmentEndDate = new DateTime($employees[$i]['employmentEnd']);
            $lastPayslipFromDate = null;
            $lastPayslipToDate = null;

            # Executes a query that gets the end date of the last active payslip for the employee from previous payruns.
            $sqlQuery =
                'SELECT ' .
                'payslips.from_date, ' .
                'payslips.to_date ' .
                'FROM ' .
                'payslips ' .
                'WHERE ' .
                'payslips.employee_id = $1 AND ' .
                'payslips.to_date < $2 AND ' .
                'payslips.status_code = \'ACTI\' ' .
                'ORDER BY ' .
                'payslips.to_date DESC ' .
                'LIMIT 1;';

            $sqlResult = $db->paramQuery($sqlQuery, [
                $employees[$i]['id'],
                $startDate->format('Y-m-d')
            ]);
            if (!$sqlResult->isValid()) {
                return (['ok' => false, 'error' => 'Database error.']);
            }

            # Checks if the employee has a previous payslip To-Date and sets the last payslip to date.
            if ($sqlResult->getRowCount() > 0) {
                $sqlRow = $sqlResult->fetchAssociative();
                $lastPayslipFromDate = new DateTime($sqlRow['from_date']);
                $lastPayslipToDate = new DateTime($sqlRow['to_date']);
            }

            # Stores all the types of employees to generate payslips for.
            $payslipCandidates = [];

            # Checks what type of employee is being processed(BWEE_CUSTOM, BWEE_TWICE_A_MONTH, NORMAL):
            if ($employees[$i]['paymentPeriod'] === 'BWEE' && $employees[$i]['bweeCustompped'] !== null) {

                $customDate = new DateTime($employees[$i]['bweeCustompped']);
                //error_log('BWEE CUSTOM [' . $employees[$i]['name'] . '] New Custom Date = ' . $customDate->format('Y-m-d'));

                # Determine where generation should start. If a payslip already exists, we ALWAYS start after it. Existing payslips must never be changed.
                if ($lastPayslipToDate !== null) {
                    $currentStart = clone $lastPayslipToDate;
                    $currentStart->modify('+1 day');
                } else {
                    $currentStart = clone $employmentStartDate;
                }
                //error_log('BWEE CUSTOM [' . $employees[$i]['name'] . '] Current Start = ' . $currentStart->format('Y-m-d'));


                /*
                * ============================================================
                * CASE 1:
                * CUSTOM DATE IS IN THE FUTURE
                * ============================================================
                */
                if ($customDate > $currentStart) {
                    while ($currentStart < $customDate && $currentStart <= $endDate) {

                        $currentEnd = clone $currentStart;
                        $currentEnd->modify('+13 days');

                        # CASE 1.1: The custom date falls inside this old cycle.
                        if ($customDate >= $currentStart && $customDate <= $currentEnd) {

                            $transitionEnd = clone $customDate;
                            $transitionEnd->modify('-1 day');

                            if ($currentStart <= $transitionEnd) {

                                $payslipCandidates[] = [
                                    'startDate' => clone $currentStart,
                                    'endDate' => clone $transitionEnd,
                                    'twmoPeriodNumber' => null,
                                    'paymentPeriodEndDay' =>
                                    (int)$transitionEnd->format('w'),
                                    'paymentDay' => null,
                                    'isTransition' => true
                                ];
                                //error_log('BWEE CUSTOM [' . $employees[$i]['name'] . '] Transition = ' . $currentStart->format('Y-m-d') . ' -> ' . $transitionEnd->format('Y-m-d'));
                            }

                            # The new custom cycle begins on the custom date.
                            $currentStart = clone $customDate;
                            break;
                        }

                        # CASE 1.2: The complete old cycle occurs before the new custom date.
                        if ($currentEnd < $customDate) {

                            if ($currentEnd >= $startDate && $currentStart <= $endDate) {
                                $candidateStart = clone $currentStart;
                                $candidateEnd = clone $currentEnd;

                                # Respect employment start date.
                                if ($candidateStart < $employmentStartDate) {
                                    $candidateStart = clone $employmentStartDate;
                                }

                                # Respect employment end date.
                                if ($employmentEndDate !== null && $candidateEnd > $employmentEndDate) {
                                    $candidateEnd = clone $employmentEndDate;
                                }

                                if ($candidateStart <= $candidateEnd) {
                                    $payslipCandidates[] = [
                                        'startDate' => $candidateStart,
                                        'endDate' => $candidateEnd,
                                        'twmoPeriodNumber' => null,
                                        'paymentPeriodEndDay' =>
                                        (int)$candidateEnd->format('w'),
                                        'paymentDay' => null,
                                        'isTransition' => false
                                    ];
                                    //error_log('BWEE OLD CYCLE [' . $employees[$i]['name'] . '] Candidate = ' . $candidateStart->format('Y-m-d') . ' -> ' . $candidateEnd->format('Y-m-d'));
                                }
                            }
                            $currentStart->modify('+14 days');
                        }
                    }
                } else if ($customDate < $currentStart) {

                    /*
                     * ============================================================
                     * CASE 2:
                     * CUSTOM DATE IS IN THE PAST
                     * ============================================================
                     */

                    # CASE 2.1: Find the first custom-cycle boundary that is on or after the current start date. Start at the custom date and move forward in 14-day increments.
                    $nextCustomCycleStart = clone $customDate;
                    while ($nextCustomCycleStart < $currentStart) {
                        $nextCustomCycleStart->modify('+14 days');
                    }

                    # CASE 2.2: If the current start does not already fall exactly on the custom cycle boundary, create a transition.
                    if ($nextCustomCycleStart > $currentStart) {

                        $transitionEnd = clone $nextCustomCycleStart;
                        $transitionEnd->modify('-1 day');

                        if ($currentStart <= $transitionEnd && $currentStart <= $endDate) {

                            if ($transitionEnd > $endDate) {
                                $transitionEnd = clone $endDate;
                            }

                            if ($employmentEndDate !== null && $transitionEnd > $employmentEndDate) {
                                $transitionEnd = clone $employmentEndDate;
                            }

                            if ($currentStart <= $transitionEnd) {
                                $payslipCandidates[] = [
                                    'startDate' => clone $currentStart,
                                    'endDate' => clone $transitionEnd,
                                    'twmoPeriodNumber' => null,
                                    'paymentPeriodEndDay' =>
                                    (int)$transitionEnd->format('w'),
                                    'paymentDay' => null,
                                    'isTransition' => true
                                ];
                                //error_log('BWEE CUSTOM [' . $employees[$i]['name'] . '] PAST Transition = ' . $currentStart->format('Y-m-d') . ' -> ' . $transitionEnd->format('Y-m-d'));
                            }
                        }
                        $currentStart = clone $nextCustomCycleStart;
                    } else {

                        # CASE 2.3: CurrentStart is already exactly on a custom cycle boundary. No transition is required.
                        //error_log('BWEE CUSTOM [' . $employees[$i]['name'] . '] Past Custom Date already aligned. Current Start = ' . $currentStart->format('Y-m-d'));
                    }
                } else {

                    /*
                    * ============================================================
                    * CASE 3:
                    * CUSTOM DATE IS EXACTLY THE NEXT START DATE
                    * ============================================================
                    */
                    //error_log('BWEE CUSTOM [' . $employees[$i]['name'] . '] Custom Date already aligned with Current Start = ' . $currentStart->format('Y-m-d'));
                }

                /*
                * ============================================================
                * GENERATE THE NEW CUSTOM 14-DAY CYCLES
                * ============================================================
                */
                while ($currentStart <= $endDate) {

                    # Do not generate anything after employment ended.
                    if ($employmentEndDate !== null && $currentStart > $employmentEndDate) {
                        break;
                    }

                    # New BWEE cycle = 14 days.
                    $currentEnd = clone $currentStart;
                    $currentEnd->modify('+13 days');

                    # Respect employment end date.
                    if ($employmentEndDate !== null && $currentEnd > $employmentEndDate) {
                        $currentEnd = clone $employmentEndDate;
                    }

                    # Respect requested payrun end date.
                    if ($currentEnd > $endDate) {
                        $currentEnd = clone $endDate;
                    }

                    # Add the new custom cycle.
                    if ($currentStart <= $currentEnd) {
                        $payslipCandidates[] = [
                            'startDate' => clone $currentStart,
                            'endDate' => clone $currentEnd,
                            'twmoPeriodNumber' => null,
                            'paymentPeriodEndDay' =>
                            (int)$currentEnd->format('w'),
                            'paymentDay' => null,
                            'isTransition' => false
                        ];
                        //error_log('BWEE NEW CYCLE [' . $employees[$i]['name'] . '] Candidate = ' . $currentStart->format('Y-m-d') . ' -> ' . $currentEnd->format('Y-m-d'));
                    }

                    # Stop once employment has ended.
                    if ($employmentEndDate !== null && $currentEnd >= $employmentEndDate) {
                        break;
                    }

                    # Stop if we reached the requested payrun end date.
                    if ($currentEnd >= $endDate) {
                        break;
                    }

                    # Move to the next cycle start date.
                    $currentStart->modify('+14 days');
                }
            } else if ($employees[$i]['paymentPeriod'] === 'TWMO') {

                # Gets the TWMO periods for the employee.
                $twmoPeriods = \PayslipUtil\getTwmoPeriods(
                    $startDate,
                    $endDate,
                    $employees[$i]['firstPeriodStart'],
                    $employees[$i]['firstPeriodEnd'],
                    $employees[$i]['secondPeriodStart'],
                    $employees[$i]['secondPeriodEnd']
                );

                # Loops through the TWMO periods.
                foreach ($twmoPeriods as $twmoPeriod) {

                    # Gets the TWMO period number.
                    $twmoPeriodNumber = (int)$twmoPeriod['period'];

                    # Checks what period is being processed and sets the end day and payment day accordingly.
                    if ($twmoPeriodNumber === 1) {
                        $configuredEndDay = $employees[$i]['firstPeriodEnd'];
                        $configuredPaymentDay = $employees[$i]['firstPeriodPaymentDay'];
                    } else {
                        $configuredEndDay = $employees[$i]['secondPeriodEnd'];
                        $configuredPaymentDay = $employees[$i]['secondPeriodPaymentDay'];
                    }

                    # We add the current start date and end date to the payslip candidates.
                    $payslipCandidates[] = [
                        'startDate' => new DateTime($twmoPeriod['startDate']->format('Y-m-d')),
                        'endDate' => new DateTime($twmoPeriod['endDate']->format('Y-m-d')),
                        'twmoPeriodNumber' => $twmoPeriodNumber,
                        'paymentPeriodEndDay' => $configuredEndDay,
                        'paymentDay' => $configuredPaymentDay
                    ];
                }
            } else {

                # Check if BWEE employees were previously on custom cycle and now on employment cycle.
                if ($employees[$i]['paymentPeriod'] === 'BWEE' && $employees[$i]['bweeCustompped'] === null && $lastPayslipFromDate !== null && $lastPayslipToDate !== null) {

                    # Calculate the Start and End dates of the first normal BWEE cycle from the employment date.
                    $normalCycleStart = clone $employmentStartDate;
                    $normalCycleEnd = clone $employmentStartDate;
                    $normalCycleEnd->modify('-1 day');
                    $normalCycleEnd = \PayslipUtil\getNextBiWeeklyPaymentDate($normalCycleEnd, $employees[$i]['paymentPeriodEndDay']);

                    # Move through the employment-based BWEE cycles until we find the cycle containing the last existing payslip.
                    while ($normalCycleEnd < $lastPayslipToDate) {

                        $normalCycleStart = clone $normalCycleEnd;
                        $normalCycleStart->modify('+1 day');
                        $normalCycleEnd = \PayslipUtil\getNextBiWeeklyPaymentDate($normalCycleEnd, $employees[$i]['paymentPeriodEndDay']);
                    }

                    # Checks whether the last payslip already matches the employment-based BWEE cycle. 
                    # If it does, no transition is required. If it does not, the employee is transitioning from a custom BWEE cycle back to the employment-date cycle.
                    $lastPayslipMatchesEmploymentCycle = $lastPayslipFromDate == $normalCycleStart && $lastPayslipToDate == $normalCycleEnd;
                    if (!$lastPayslipMatchesEmploymentCycle) {

                        # The transition starts immediately after the last existing payslip and The transition ends at the employment-cycle boundary.
                        $transitionStart = clone $lastPayslipToDate;
                        $transitionStart->modify('+1 day');
                        $transitionEnd = clone $normalCycleEnd;

                        if ($transitionStart < $startDate) {
                            $transitionStart = clone $startDate;
                        }

                        if ($transitionEnd > $endDate) {
                            $transitionEnd = clone $endDate;
                        }

                        if ($employmentEndDate !== null && $transitionEnd > $employmentEndDate) {
                            $transitionEnd = clone $employmentEndDate;
                        }

                        if ($transitionStart <= $transitionEnd) {

                            $payslipCandidates[] = [
                                'startDate' => clone $transitionStart,
                                'endDate' => clone $transitionEnd,
                                'twmoPeriodNumber' => null,
                                'paymentPeriodEndDay' => $employees[$i]['paymentPeriodEndDay'],
                                'paymentDay' => null,
                                'isTransition' => true
                            ];
                            //error_log('BWEE EMPLOYMENT TRANSITION [' . $employees[$i]['name'] . '] ' . $transitionStart->format('Y-m-d') . ' -> ' . $transitionEnd->format('Y-m-d'));

                            # Update the last payslip to date to be the end date of the transition so the normal BWEE cycle logic can continue after the transition. This is only an in-memory value and does not modify the existing database payslip.
                            $lastPayslipToDate = clone $transitionEnd;
                        }
                    }
                }

                # Checks if last payslip to date is not null and gets the payslip end date.
                if ($lastPayslipToDate !== null) {
                    # Sets the payslip end date as the last payslip to date plus 1 day.
                    $payslipEndDate = new DateTime($lastPayslipToDate->format('Y-m-d'));
                    $payslipEndDate->modify('+1 day');
                } else if ($employees[$i]['paymentPeriod'] === 'BWEE' && $employees[$i]['bweeCustompped'] !== null) {
                    # Sets the payslip end date as the BWEE custom anchor.
                    $payslipEndDate = new DateTime($employees[$i]['bweeCustompped']);
                } else {
                    # Sets the payslip end date as the employment start date.
                    $payslipEndDate = new DateTime($employmentStartDate->format('Y-m-d'));
                }

                # Calculates the payslip end date depending on the payment period.
                if ($employees[$i]['paymentPeriod'] === 'MONT') {
                    # If the employees paymentPeriodEndDay is lower than 1 work from last day - paymentPeriodEndDay
                    if ($employees[$i]['paymentPeriodEndDay'] < 1) {
                        $payslipEndDate->setDate($payslipEndDate->format('Y'), intval($payslipEndDate->format('m')) + 1, $employees[$i]['paymentPeriodEndDay']);
                    } else {
                        $payslipEndDate->setDate($payslipEndDate->format('Y'), $payslipEndDate->format('m'), $employees[$i]['paymentPeriodEndDay']);
                    }
                } else if ($employees[$i]['paymentPeriod'] === 'WEEK') {
                    $payslipEndDate->modify('-1 day');
                    $payslipEndDate = \PayslipUtil\getNextWeeklyPaymentDate($payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                } else if ($employees[$i]['paymentPeriod'] === 'BWEE' && $employees[$i]['bweeCustompped'] === null) {
                    $payslipEndDate->modify('-1 day');
                    $payslipEndDate = \PayslipUtil\getNextBiWeeklyPaymentDate($payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                }

                # Make sure the date is on or past the period start date as well as employment date.
                while ($payslipEndDate < $startDate || $payslipEndDate < $employmentStartDate) {

                    # Gets the next payment date depending on the payment period.
                    if ($employees[$i]['paymentPeriod'] === 'MONT') {
                        $payslipEndDate = \PayslipUtil\getNextMonthlyPaymentDate($payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                    } else if ($employees[$i]['paymentPeriod'] === 'WEEK') {
                        $payslipEndDate = \PayslipUtil\getNextWeeklyPaymentDate($payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                    } else if ($employees[$i]['paymentPeriod'] === 'BWEE') {
                        $payslipEndDate = \PayslipUtil\getNextBiWeeklyPaymentDate($payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                    }
                }

                # Make sure the end date is not after employment end date
                if ($employmentEndDate !== null && $payslipEndDate > $employmentEndDate) {
                    $payslipEndDate = new DateTime($employmentEndDate->format('Y-m-d'));
                }

                # Loop till we have all payslips for the given period
                while ($payslipEndDate <= $endDate) {

                    # Gets the payslip start date depending on the payment period.
                    if ($employees[$i]['paymentPeriod'] === 'MONT') {
                        $payslipStartDate = \PayslipUtil\getMonthlyPayslipStartDate($payslipEndDate);
                    } else if ($employees[$i]['paymentPeriod'] === 'WEEK') {
                        $payslipStartDate = \PayslipUtil\getWeeklyPayslipStartDate($payslipEndDate);
                    } else {
                        $payslipStartDate = \PayslipUtil\getBiWeeklyPayslipStartDate($payslipEndDate);
                    }

                    # Sets the payment period end day.
                    $paymentPeriodEndDay = $employees[$i]['paymentPeriodEndDay'];
                    if ($employees[$i]['paymentPeriod'] === 'BWEE' && $employees[$i]['bweeCustompped'] !== null) {
                        $paymentPeriodEndDay = (int)$payslipEndDate->format('w');
                    }

                    # Adds the payslip to the payslip candidates array.
                    $payslipCandidates[] = [
                        'startDate' => new DateTime($payslipStartDate->format('Y-m-d')),
                        'endDate' => new DateTime($payslipEndDate->format('Y-m-d')),
                        'twmoPeriodNumber' => null,
                        'paymentPeriodEndDay' => $paymentPeriodEndDay,
                        'paymentDay' => null
                    ];

                    /*
                     * Break to prevent unnecessary or invalid payslips from being added after employement end date.
                     * Note: All current qualifying candidate dates was already appended before this check, so the final payslip of an employee won't be lost.
                     */
                    if ($employmentEndDate !== null && $payslipEndDate >= $employmentEndDate) {
                        break;
                    }

                    # Move to the next period end date.
                    if ($employees[$i]['paymentPeriod'] === 'MONT') {
                        $payslipEndDate = \PayslipUtil\getNextMonthlyPaymentDate($payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                    } else if ($employees[$i]['paymentPeriod'] === 'WEEK') {
                        $payslipEndDate = \PayslipUtil\getNextWeeklyPaymentDate($payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                    } else {
                        $payslipEndDate = \PayslipUtil\getNextBiWeeklyPaymentDate($payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                    }
                }
            }

            # Process candidates in chronological order.
            usort(
                $payslipCandidates,
                function (array $firstCandidate, array $secondCandidate): int {
                    $startComparison =
                        $firstCandidate['startDate'] <=> $secondCandidate['startDate'];

                    if ($startComparison !== 0) {
                        return $startComparison;
                    }

                    return $firstCandidate['endDate'] <=> $secondCandidate['endDate'];
                }
            );

            # Load active payslips belonging to other payruns.
            $sqlQuery =
                'SELECT ' .
                'payslips.from_date, ' .
                'payslips.to_date ' .
                'FROM ' .
                'payslips ' .
                'WHERE ' .
                'payslips.employee_id = $1 AND ' .
                'payslips.status_code = \'ACTI\' AND ' .
                'payslips.payrun_id != $2 ' .
                'ORDER BY ' .
                'payslips.from_date ASC, ' .
                'payslips.to_date ASC;';

            $sqlResult = $db->paramQuery($sqlQuery, [
                $employees[$i]['id'],
                $currentPayrunId
            ]);

            if (!$sqlResult->isValid()) {
                return [
                    'ok' => false,
                    'error' => 'Database error.'
                ];
            }

            $existingPayslipPeriods = [];

            while ($sqlRow = $sqlResult->fetchAssociative()) {
                $existingPayslipPeriods[] = [
                    'startDate' => new DateTime($sqlRow['from_date']),
                    'endDate' => new DateTime($sqlRow['to_date'])
                ];
            }

            # Tracks dates covered by candidates accepted during this generation.
            $latestAcceptedCandidateEndDate = null;

            /*
            * ------------------------------------------------------------
            * BWEE PERIOD TRACKING
            * ------------------------------------------------------------
            * Existing payslips may already occupy BWEE periods.We therefore track the highest existing period for each SARS tax year and continue from there.
            */

            $bweeNextPeriodBySarsYear = [];
            if ($employees[$i]['paymentPeriod'] === 'BWEE') {

                $sqlQuery =
                    'SELECT ' .
                    'sars_year, ' .
                    'MAX(period) AS max_period ' .
                    'FROM ' .
                    'payslips ' .
                    'WHERE ' .
                    'employee_id = $1 AND ' .
                    'payment_period_code = \'BWEE\' AND ' .
                    'status_code = \'ACTI\' ' .
                    'GROUP BY ' .
                    'sars_year;';
                $sqlResult = $db->paramQuery($sqlQuery, [$employees[$i]['id']]);
                if (!$sqlResult->isValid()) {
                    return ['ok' => false, 'error' => 'Database error.'];
                }

                while ($sqlRow = $sqlResult->fetchAssociative()) {
                    $sarsYear = (int)$sqlRow['sars_year'];
                    $maxPeriod = (int)$sqlRow['max_period'];
                    $bweeNextPeriodBySarsYear[$sarsYear] = $maxPeriod + 1;
                }
            }

            # Prepare a list of potential payslips.
            foreach ($payslipCandidates as $candidate) {

                # Set the payslip start and end dates.
                $payslipStartDate = new DateTime($candidate['startDate']->format('Y-m-d'));
                $payslipEndDate = new DateTime($candidate['endDate']->format('Y-m-d'));
                $skipCandidate = false;

                # Reconcile the candidate with active payslips from other payruns.
                foreach ($existingPayslipPeriods as $existingPeriod) {
                    $existingStartDate = $existingPeriod['startDate'];
                    $existingEndDate = $existingPeriod['endDate'];

                    # No overlap exists.
                    if ($existingEndDate < $payslipStartDate || $existingStartDate > $payslipEndDate) {
                        continue;
                    }

                    # If an existing payslip starts inside the candidate period, reject the candidate, with an error message.
                    if ($existingStartDate > $payslipStartDate) {
                        return [
                            'ok' => false,
                            'error' =>
                            'A payslip for employee \'' .
                                $employees[$i]['name'] .
                                '\' cannot be generated for the period \'' .
                                $payslipStartDate->format('Y-m-d') .
                                ' to ' .
                                $payslipEndDate->format('Y-m-d') .
                                '\' because an existing active payslip begins inside this period.'
                        ];
                    }

                    # The existing payslip completely covers the candidate.
                    if ($existingEndDate >= $payslipEndDate) {
                        $skipCandidate = true;
                        break;
                    }

                    # Only the beginning overlaps, so begin after the existing payslip.
                    $payslipStartDate = new DateTime($existingEndDate->format('Y-m-d'));
                    $payslipStartDate->modify('+1 day');
                }

                if ($skipCandidate) {
                    continue;
                }

                # Prevent overlap between candidates generated in this payrun.
                if ($latestAcceptedCandidateEndDate !== null) {
                    # The previous candidate completely covers this candidate.
                    if ($payslipEndDate <= $latestAcceptedCandidateEndDate) {
                        continue;
                    }

                    # Correct a partial inherent overlap between generated candidates.
                    if ($payslipStartDate <= $latestAcceptedCandidateEndDate) {
                        $payslipStartDate = new DateTime($latestAcceptedCandidateEndDate->format('Y-m-d'));
                        $payslipStartDate->modify('+1 day');
                    }
                }

                # Restrict the period to the employee's employment dates.
                if ($payslipStartDate < $employmentStartDate) {
                    $payslipStartDate = new DateTime($employmentStartDate->format('Y-m-d'));
                }

                # Restrict the period to the employee's employment dates.
                if ($employmentEndDate !== null && $payslipEndDate > $employmentEndDate) {
                    $payslipEndDate = new DateTime($employmentEndDate->format('Y-m-d'));
                }

                # Reject invalid adjusted date range.
                if ($payslipStartDate > $payslipEndDate) {
                    continue;
                }

                # Calculate the SARS year.
                $sarsYear = (int)$payslipEndDate->format('Y');
                if ((int)$payslipEndDate->format('n') >= 3 && (int)$payslipEndDate->format('n') <= 12) {
                    $sarsYear++;
                }

                # Calculate the payslip period.
                if ($employees[$i]['paymentPeriod'] === 'MONT') {
                    $payslipPeriod = \PayslipUtil\getMonthlyPayslipPeriod($payslipEndDate);
                } else if ($employees[$i]['paymentPeriod'] === 'WEEK') {
                    $payslipPeriod = \PayslipUtil\getWeeklyPayslipPeriod($payslipEndDate, $payslipEndDate, $employees[$i]['paymentPeriodEndDay']);
                } else if ($employees[$i]['paymentPeriod'] === 'BWEE') {
                    //$payslipPeriod = \PayslipUtil\getBiWeeklyPayslipPeriod($payslipEndDate, new DateTime($employees[$i]['bweeAnchorDate']));

                    // BWEE periods are chronological within each SARS tax year.Existing payslips determine where we continue.
                    if (!isset($bweeNextPeriodBySarsYear[$sarsYear])) {
                        // No existing BWEE payslip exists in this SARS tax year. Therefore this is period 1.
                        $bweeNextPeriodBySarsYear[$sarsYear] = 1;
                    }
                    $payslipPeriod = $bweeNextPeriodBySarsYear[$sarsYear];
                    $bweeNextPeriodBySarsYear[$sarsYear]++;
                } else {
                    # TWMO has two periods per SARS tax month.
                    $calendarMonth = (int)$payslipEndDate->format('n');
                    $sarsMonth = $calendarMonth >= 3 ? $calendarMonth - 2 : $calendarMonth + 10;

                    # Calculate which TWMO period it is.
                    $payslipPeriod = (($sarsMonth - 1) * 2) + $candidate['twmoPeriodNumber'];
                }

                # Check whether the payslip already exists.
                $sqlQuery =
                    'SELECT ' .
                    'period, from_date, to_date ' .
                    'FROM ' .
                    'payslips ' .
                    'WHERE ' .
                    'employee_id = $1 AND ' .
                    'sars_year = $2 AND ' .
                    'period = $3 AND ' .
                    'payment_period_code = $4 AND ' .
                    'status_code = \'ACTI\';';

                $sqlResult = $db->paramQuery($sqlQuery, [
                    $employees[$i]['id'],
                    $sarsYear,
                    $payslipPeriod,
                    $employees[$i]['paymentPeriod']
                ]);

                if (!$sqlResult->isValid()) {
                    return [
                        'ok' => false,
                        'error' => 'Database error.'
                    ];
                }

                if ($sqlResult->getRowCount() >= 1) {
                    continue;
                }

                $employees[$i]['payslips'][] = [
                    'employee' => [
                        'id' => $employees[$i]['id'],
                        'name' => $employees[$i]['name'],
                        'age' => $employees[$i]['age'],
                        'paymentPeriodEndDay' => $candidate['paymentPeriodEndDay']
                    ],
                    'taxPeriod' => [
                        'type' => $employees[$i]['paymentPeriod'],
                        'number' => $payslipPeriod,
                        'taxYear' => $sarsYear
                    ],
                    'payeBonusCalculationTypeCode' =>
                    $payeBonusCalculationTypeCode,
                    'fromDate' => $payslipStartDate->format('Y-m-d'),
                    'toDate' => $payslipEndDate->format('Y-m-d'),
                    'items' => []
                ];

                # This accepted candidate now covers dates through to its end date.
                if ($latestAcceptedCandidateEndDate === null || $payslipEndDate > $latestAcceptedCandidateEndDate) {
                    $latestAcceptedCandidateEndDate = new DateTime($payslipEndDate->format('Y-m-d'));
                }
            }

            # Generate the payslip items for the specified payslips and get the result
            for ($j = 0; $j < count($employees[$i]['payslips']); $j++) {
                # NOTE: 
                # The loan calculation section is simply to help fascilitate loan calculations where
                # an employee has more than one loan payment per payrun, these values will be discarded when the payslip is stored
                $employees[$i]['payslips'][$j]['loanCalculation'] = [
                    'loanId' => $loanId,
                    'numLoanPaymentsMade' => $numLoanPaymentsMade,
                    'totalLoanCapitalPaid' => $totalLoanCapitalPaid
                ];

                # Generate the payslip items.
                $result = $this->generatePayslipItems($db, $employees[$i]['payslips'][$j], $payeBonusCalculationTypeCode);
                if ($result['ok'] !== true) {
                    return (['ok' => false, 'error' => $result['error']]);
                }

                # Save the payslip items
                $employees[$i]['payslips'][$j]['items'] = $result['payslipItems'];

                # Update the loan calculations, if any
                foreach ($result['payslipItems'] as $payslipItem) {
                    # Is it an employee loan item?
                    if (($payslipItem['type']['code'] === '2008') && ($payslipItem['loan']['id'] !== null)) {
                        $loanId = $payslipItem['loan']['id'];
                        $numLoanPaymentsMade = $numLoanPaymentsMade + 1;
                        $totalLoanCapitalPaid = $totalLoanCapitalPaid + $payslipItem['amount'] - $payslipItem['loan']['interestAmount'];
                    }
                }
            }

            # Re-calculate the payslips
            $result = $this->recalculatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $employees[$i]['payslips']);
            if ($result['ok'] !== true) {
                return (['ok' => false, 'error' => $result['error']]);;
            }
            $payslips = array_merge($payslips, $result['payslips']);
        }

        return (['ok' => true, 'payslips' => $payslips]);
    }

    private function createImportedPayslip($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $departmentId, $payrunImportData)
    {

        # Queries the database to retrieve the employees information.
        $sqlQuery = '
            SELECT
                id,
                alias,
                EXTRACT(YEAR FROM age(CURRENT_DATE, date_of_birth)) AS employee_age,
                payment_period_code,
                payment_period_end_day,
                first_period_start,
                first_period_end,
                first_period_payment_day,
                second_period_start, 
                second_period_end,
                second_period_payment_day,
                employment_start_date,
                employment_end_date
            FROM employees
            WHERE code = $1;
        ';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunImportData->employeeNumber]);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        # Checks if the employee exists.
        if ($sqlResult->getRowCount() === 0) {
            return ['ok' => false, 'error' => 'Employee not found.'];
        }

        # Stores the employee info in the employee variable.
        $employee = $sqlResult->fetchAssociative();
        $employmentStart = new DateTime($employee['employment_start_date']);
        $employmentEnd = $employee['employment_end_date'] ? new DateTime($employee['employment_end_date']) : null;

        # Gets the payslips from and to date and validates it.
        $fromDate = new DateTime($payrunImportData->paymentPeriodFrom);
        $toDate   = new DateTime($payrunImportData->paymentPeriodTo);

        if ($fromDate > $toDate) {
            return ['ok' => false, 'error' => 'Payslip start date is after the end date.'];
        }

        if ($fromDate < $employmentStart) {
            return ['ok' => false, 'error' => 'Payslip starts before employment.'];
        }

        if ($employmentEnd !== null && $toDate > $employmentEnd) {
            return ['ok' => false, 'error' => 'Payslip ends after employment.'];
        }

        # Calculates the sars financial year (2025 or 2026 or 2027).
        $sarsYear = (int)$toDate->format('Y');
        if ((int)$toDate->format('n') >= 3) {
            $sarsYear++;
        }

        $paymentPeriodEndDay = $employee['payment_period_end_day'];

        # Retrieves the employees payslip period.
        switch ($employee['payment_period_code']) {
            case 'MONT':
                $period = \PayslipUtil\getMonthlyPayslipPeriod($toDate);
                break;
            case 'WEEK':
                $period = \PayslipUtil\getWeeklyPayslipPeriod(
                    $toDate,
                    $toDate,
                    $employee['payment_period_end_day']
                );
                break;
            case 'BWEE':
                $period = \PayslipUtil\getBiWeeklyPayslipPeriod(
                    $toDate,
                    $toDate,
                    $employee['payment_period_end_day']
                );
                break;
            case 'TWMO':
                $twmoPeriods = \PayslipUtil\getTwmoPeriods(
                    $toDate,
                    $toDate,
                    (int)$employee['first_period_start'],
                    (int)$employee['first_period_end'],
                    (int)$employee['second_period_start'],
                    (int)$employee['second_period_end']
                );
                if (count($twmoPeriods) !== 1) {
                    return [
                        'ok' => false,
                        'error' =>
                        'The imported payslip end date does not match a configured twice-monthly period end date.'
                    ];
                }

                $twmoPeriodNumber =
                    (int)$twmoPeriods[0]['period'];

                $calendarMonth =
                    (int)$toDate->format('n');

                $sarsMonth =
                    $calendarMonth >= 3
                    ? $calendarMonth - 2
                    : $calendarMonth + 10;

                $period =
                    (($sarsMonth - 1) * 2) +
                    $twmoPeriodNumber;

                $paymentPeriodEndDay =
                    $twmoPeriodNumber === 1
                    ? (int)$employee['first_period_end']
                    : (int)$employee['second_period_end'];

                break;
            default:
                return ['ok' => false, 'error' => 'Unknown payment period.'];
        }

        # Checks if the payslip already exists.
        $sqlQuery = "
            SELECT 1
            FROM payslips
            WHERE employee_id = \$1
            AND sars_year = \$2
            AND period = \$3
            AND payment_period_code = \$4
            AND status_code = 'ACTI'
            LIMIT 1;
        ";

        $sqlResult = $db->paramQuery($sqlQuery, [
            $employee['id'],
            $sarsYear,
            $period,
            $employee['payment_period_code']
        ]);

        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        if ($sqlResult->getRowCount() > 0) {
            return ['ok' => false, 'error' => 'Payslip already exists.'];
        }
        # Creates the paysilp object
        $payslip = [
            'employee' => [
                'id' => $employee['id'],
                'name' => $employee['alias'],
                'age' => $employee['employee_age'],
                'paymentPeriodEndDay' => $paymentPeriodEndDay
            ],
            'taxPeriod' => [
                'type' => $employee['payment_period_code'],
                'number' => $period,
                'taxYear' => $sarsYear
            ],
            'payeBonusCalculationTypeCode' => $payeBonusCalculationTypeCode,
            'fromDate' => $fromDate->format('Y-m-d'),
            'toDate' => $toDate->format('Y-m-d'),
            'items' => [],
            'loanCalculation' => [
                'loanId' => null,
                'numLoanPaymentsMade' => 0,
                'totalLoanCapitalPaid' => 0.00
            ]
        ];
        # Adds the imported payslip items to the payslip object.
        $items = $this->createImportPayslipItems($db, $payslip, $payeBonusCalculationTypeCode, $payrunImportData);

        if ($items['ok'] !== true) {
            return $items;
        }

        $payslip['items'] = $items['payslipItems'];

        foreach ($items['payslipItems'] as $item) {
            if ($item['type']['code'] === '2008' && $item['loan']['id'] !== null) {
                $payslip['loanCalculation']['loanId'] = $item['loan']['id'];
                $payslip['loanCalculation']['numLoanPaymentsMade']++;
                $payslip['loanCalculation']['totalLoanCapitalPaid'] += $item['amount'] - $item['loan']['interestAmount'];
            }
        }

        $recalc = $this->recalculatePayslips($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, [$payslip]);

        if ($recalc['ok'] !== true) {
            return $recalc;
        }

        return ['ok' => true, 'payslips' => $recalc['payslips']];
    }

    // Function to generate and return the payslip items for a given payslip
    // 
    //  payslip                 An array describing the payslip
    // 
    //  payslip = [
    //      'fromDate',                 // The payslip from date
    //      'toDate',                   // The payslip to date
    //      'employee' => [
    //          'id',                   // The employee id
    //          'name',                 // The employee name
    //          'age',                  // The employee age
    //          'paymentPeriodEndDay'   // The employee payment day
    //      ],
    //      'taxPeriod' => [
    //          'type',                 // The tax period type
    //          'number',               // The tax period number
    //          'taxYear'               // The tax period year
    //      ],
    //      'items' => []
    //  ]
    // 
    // Returns
    //  [
    //      'id',                   // The payslip item id
    //      'type' => [
    //          'code',             // The payslip item type code
    //          'unitCode'          // The payslip item type unit code
    //      ],
    //      'category' => [
    //          'code'              // The payslip item category code
    //      ],
    //      'providentFund' => [
    //          'id',
    //          'employeeAmount',
    //          'employerAmount',
    //          'rfiItems' => [
    //              'payslipItemTypeCode',
    //              'percentage'
    //           ]
    //      ],
    //      'loan' => [
    //          'id' => null
    //      ],
    //      'description',          // The payslip item description
    //      'accrualDate',          // The payslip item accrual date
    //      'autoCalculate',        // Whether the payslip item should be calculated automatically
    //      'units',                // The payslip item units
    //      'rate',                 // The payslip item rate
    //      'amount'                // The payslip item amount
    //      'includeInNettPay'      // Whether the amount should be included in nett pay
    //  ]
    private function createImportPayslipItems($db, $payslip, $payeBonusCalculationTypeCode, $payrunImportData)
    {
        # Clear the payslip items
        $payslip['items'] = [];

        # Basic Salary
        if ($payrunImportData->basicSalary !== null) {
            $config = $this->getPayslipConfigItem($db, $payslip['employee']['id'], '1000');
            if ($config !== null) {
                $this->addImportedPayslipItem($payslip, $config, $payrunImportData->basicSalary);
            }
        }

        # Leave Payout
        if ($payrunImportData->leavePaidOut !== null) {
            $config = $this->getPayslipConfigItem($db, $payslip['employee']['id'], '1006');
            if ($config !== null) {
                $this->addImportedPayslipItem($payslip, $config, $payrunImportData->leavePaidOut);
            }
        }

        # Other Deductions
        if ($payrunImportData->otherDeductions !== null) {
            $config = $this->getPayslipConfigItem($db, $payslip['employee']['id'], '2002');
            if ($config !== null) {
                $this->addImportedPayslipItem($payslip, $config, $payrunImportData->otherDeductions);
            }
        }

        # Employee UIF Contribution
        if ($payrunImportData->uifContribution !== null) {
            $config = $this->getPayslipConfigItem($db, $payslip['employee']['id'], '2003');
            if ($config !== null) {
                $this->addImportedPayslipItem($payslip, $config, $payrunImportData->uifContribution);
            }
        }

        # PAYE
        if ($payrunImportData->paye !== null) {
            $config = $this->getPayslipConfigItem($db, $payslip['employee']['id'], '2001');
            if ($config !== null) {
                $this->addImportedPayslipItem($payslip, $config, $payrunImportData->paye);
            }
        }

        $payslip['payeBonusCalculationTypeCode'] = $payeBonusCalculationTypeCode;

        \PayslipUtil\calculatePayslipItems($payslip);

        return [
            'ok' => true,
            'payslipItems' => $payslip['items']
        ];
    }

    private function getPayslipConfigItem($db, $employeeId, $typeCode)
    {
        # Retrieves all information about the payslip item.
        $sql =
            'SELECT ' .
            'payslip_item_type_code, ' .
            'payslip_category_code, ' .
            'payslip_item_unit_code, ' .
            'description, ' .
            'payslip_config_items.auto_calculate, ' .
            'payslip_config_items.include_in_nett_pay ' .
            'FROM payslip_config_items ' .
            'LEFT JOIN payslip_item_types ' .
            'ON payslip_config_items.payslip_item_type_code = payslip_item_types.code ' .
            'WHERE employee_id = $1 ' .
            'AND payslip_item_type_code = $2 ' .
            'LIMIT 1;';

        $result = $db->paramQuery($sql, [
            $employeeId,
            $typeCode
        ]);

        if (!$result->isValid()) {
            return null;
        }

        if ($result->getRowCount() == 0) {
            return null;
        }

        return $result->fetchAssociative();
    }

    private function addImportedPayslipItem(&$payslip, $config, $amount)
    {
        # Adds an imported payslip item to the payslip.
        $payslip['items'][] = [
            'id' => null,

            'type' => [
                'code' => $config['payslip_item_type_code'],
                'unitCode' => $config['payslip_item_unit_code']
            ],

            'category' => [
                'code' => $config['payslip_category_code']
            ],

            'providentFund' => [
                'id' => null,
                'employeeAmount' => null,
                'employerAmount' => null,
                'rfiItems' => []
            ],

            'loan' => [
                'id' => null
            ],

            'description' => $config['description'],

            'autoCalculate' => $config['auto_calculate'],

            'units' => null,

            'rate' => null,

            'amount' => $amount,

            'includeInNettPay' => $config['include_in_nett_pay']
        ];
    }

    private function generatePayslipItems($db, $payslip, $payeBonusCalculationTypeCode)
    {
        // Clear the payslip items, if any
        $payslip['items'] = [];

        $employeeId = $payslip['employee']['id'];
        // $employeeName = $payslip['employee']['name'];
        $fromDate = $payslip['fromDate'];
        $toDate = $payslip['toDate'];

        // Load all payslip config items that are not once off items
        $sqlQuery =
            'SELECT ' .
            'payslip_item_type_code, ' .
            'payslip_category_code, ' .
            'payslip_item_unit_code, ' .
            'payslip_config_items.unit_source_code, ' .
            'description, ' .
            'payslip_config_items.auto_calculate, ' .
            'amount, ' .
            'payslip_config_items.include_in_nett_pay ' .
            'FROM ' .
            'payslip_config_items ' .
            'LEFT JOIN ' .
            'payslip_item_types ON payslip_config_items.payslip_item_type_code = payslip_item_types.code ' .
            'WHERE ' .
            'employee_id = $1 AND accrual_date IS NULL;';
        $sqlResult = $db->paramQuery($sqlQuery, [$employeeId]);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        // Add the non-once off items to the payslip
        $unitValue = null;
        $rateValue = null;
        $amount = null;
        $includeInNettPay = false;
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            $unitValue = null;
            $rateValue = null;
            $amount = null;

            // Does the payslip item require a rate or unit value?
            if ($sqlRow['payslip_item_unit_code'] === 'PHOU' || $sqlRow['payslip_item_unit_code'] === 'PDAY' || $sqlRow['payslip_item_unit_code'] === 'PKIL') {
                // Set the rate value 
                $rateValue = doubleval($sqlRow['amount']);

                // Should the unit value be determined from the attendance register?
                if (($sqlRow['payslip_item_unit_code'] === 'PHOU') && ($sqlRow['unit_source_code'] === 'ATTE')) {
                    // Get the hours worked from the attenance register
                    $sqlAttendanceQuery =
                        'WITH attendance AS ( ' .
                        'SELECT ' .
                        '(EXTRACT(EPOCH FROM ' .
                        'LEAST(time_out, TO_TIMESTAMP($2 || \' 23:59:59\', \'YYYY-MM-DD HH24:MI:SS\')) - ' .
                        'GREATEST(time_in, TO_TIMESTAMP($1 || \' 00:00:00\', \'YYYY-MM-DD HH24:MI:SS\')) ' .
                        ') / 3600) AS hours_worked ' .
                        'FROM ' .
                        'employee_attendance ' .
                        'WHERE ' .
                        'time_out IS NOT NULL AND ( ' .
                        '(time_out >= TO_TIMESTAMP($1 || \' 00:00:00\', \'YYYY-MM-DD HH24:MI:SS\')) AND ' .
                        '(time_in <= TO_TIMESTAMP($2 || \' 23:59:59\', \'YYYY-MM-DD HH24:MI:SS\')) ' .
                        ') AND ' .
                        'employee_id = $3 ' .
                        ') ' .
                        'SELECT SUM(hours_worked) AS hours_worked FROM attendance;';
                    $sqlAttendanceResult = $db->paramQuery($sqlAttendanceQuery, [
                        $fromDate,
                        $toDate,
                        $employeeId
                    ]);
                    if (!$sqlAttendanceResult->isValid()) {
                        return ['ok' => false, 'error' => 'Database error.'];
                    }
                    $sqlAttendanceRow = $sqlAttendanceResult->fetchAssociative();
                    if ($sqlAttendanceRow['hours_worked'] !== null) {
                        $unitValue = round($sqlAttendanceRow['hours_worked'], 2);
                        $amount = $rateValue * $unitValue;
                    }
                }
            } else {
                if ($sqlRow['amount'] !== null) $amount = doubleval($sqlRow['amount']);
            }

            $includeInNettPay = $sqlRow['include_in_nett_pay'];
            $payslip['items'][] = [
                'id' => null,
                'type' => [
                    'code' => $sqlRow['payslip_item_type_code'],
                    'unitCode' => $sqlRow['payslip_item_unit_code']
                ],
                'category' => [
                    'code' => $sqlRow['payslip_category_code']
                ],
                'providentFund' => [
                    'id' => null,
                    'employeeAmount' => null,
                    'employerAmount' => null,
                    'rfiItems' => []
                ],
                'loan' => [
                    'id' => null
                ],
                'description' => $sqlRow['description'],
                'autoCalculate' => $sqlRow['auto_calculate'],
                'units' => $unitValue,
                'rate' => $rateValue,
                'amount' => $amount,
                'includeInNettPay' => $includeInNettPay
            ];
        }

        // Load all payslip config items that are once off items
        $sqlQuery =
            'SELECT ' .
            'payslip_item_type_code, ' .
            'payslip_category_code, ' .
            'payslip_item_unit_code, ' .
            'description, ' .
            'payslip_config_items.auto_calculate, ' .
            'amount, ' .
            'payslip_config_items.include_in_nett_pay ' .
            'FROM ' .
            'payslip_config_items ' .
            'LEFT JOIN ' .
            'payslip_item_types ON payslip_config_items.payslip_item_type_code = payslip_item_types.code ' .
            'WHERE ' .
            'employee_id = $1 AND accrual_date IS NOT NULL AND (accrual_date >= $2 AND accrual_date <= $3);';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $employeeId,   // employee_id
            $fromDate,     // accrual_date
            $toDate        // accrual_date
        ]);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        // Add the once off items to the payslip
        $unitValue = null;
        $rateValue = null;
        $amount = null;
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            $unitValue = null;
            $rateValue = null;
            $amount = null;

            if ($sqlRow['payslip_item_unit_code'] === 'PHOU' || $sqlRow['payslip_item_unit_code'] === 'PDAY' || $sqlRow['payslip_item_unit_code'] === 'PKIL') {
                $rateValue = doubleval($sqlRow['amount']);
            } else {
                if ($sqlRow['amount'] !== null) $amount = doubleval($sqlRow['amount']);
            }

            $includeInNettPay = $sqlRow['include_in_nett_pay'];
            $payslip['items'][] = [
                'id' => null,
                'type' => [
                    'code' => $sqlRow['payslip_item_type_code'],
                    'unitCode' => $sqlRow['payslip_item_unit_code']
                ],
                'category' => [
                    'code' => $sqlRow['payslip_category_code']
                ],
                'providentFund' => [
                    'id' => null,
                    'employeeAmount' => null,
                    'employerAmount' => null,
                    'rfiItems' => []
                ],
                'loan' => [
                    'id' => null
                ],
                'description' => $sqlRow['description'],
                'autoCalculate' => $sqlRow['auto_calculate'],
                'units' => $unitValue,
                'rate' => $rateValue,
                'amount' => $amount,
                'includeInNettPay' => $includeInNettPay
            ];
        }

        // Load all the provident fund items, if any
        $sqlQuery =
            'SELECT ' .
            'provident_funds.id, ' .
            'provident_funds.name, ' .
            'provident_funds.provident_fund_calculation_type_code, ' .
            'provident_funds.employee_amount, ' .
            'provident_funds.employer_amount, ' .
            'provident_funds.category_factor, ' .
            'provident_funds.is_active ' .
            'FROM ' .
            'provident_funds ' .
            'LEFT JOIN ' .
            'provident_fund_calculation_types ON provident_fund_calculation_types.code = provident_funds.provident_fund_calculation_type_code ' .
            'LEFT JOIN ' .
            'provident_fund_members ON provident_fund_members.provident_fund_id = provident_funds.id ' .
            'WHERE ' .
            'provident_funds.is_active IS TRUE AND ' .
            'provident_fund_members.employee_id = $1 ' .
            'ORDER BY ' .
            'provident_funds.name ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [$employeeId]);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        // For every provident fund the employee is a member of
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            $autoCalculate = false;
            $employeeAmount = null;
            $employerAmount = null;
            $rfiItems = [];

            // Is the provident fund calculation based on retirement fund income items?
            if ($sqlRow['provident_fund_calculation_type_code'] === 'PRFI') {
                $autoCalculate = true;

                // Get all the relevant retirement fund income items
                $rfiItemSqlQuery =
                    'SELECT ' .
                    'payslip_config_items.payslip_item_type_code, ' .
                    'employee_rfi_items.percentage ' .
                    'FROM ' .
                    'payslip_config_items ' .
                    'LEFT JOIN ' .
                    'employee_rfi_items ON employee_rfi_items.payslip_config_item_id = payslip_config_items.id AND ' .
                    'employee_rfi_items.provident_fund_id = $1 ' .
                    'WHERE ' .
                    'employee_rfi_items.id IS NOT NULL AND ' .
                    'payslip_config_items.employee_id = $2;';
                $rfiItemSqlResult = $db->paramQuery($rfiItemSqlQuery, [$sqlRow['id'], $employeeId]);
                if (!$rfiItemSqlResult->isValid()) {
                    return ['ok' => false, 'error' => 'Database error.'];
                }

                while ($rfiItemSqlRow = $rfiItemSqlResult->fetchAssociative()) {
                    $rfiItems[] = [
                        'payslipItemTypeCode'  => $rfiItemSqlRow['payslip_item_type_code'],
                        'percentage' => $rfiItemSqlRow['percentage']
                    ];
                }
            } else {
                $employeeAmount = doubleval($sqlRow['employee_amount']);
                $employerAmount = doubleval($sqlRow['employer_amount']);
            }

            // Add payslip item for employee provident fund deduction, if any
            if (doubleval($sqlRow['employee_amount']) > 0.009) {
                $payslip['items'][] = [
                    'id' => null,
                    'type' => [
                        'code' => '2006',
                        'unitCode' => 'FIXE'
                    ],
                    'category' => [
                        'code' => 'DEDU'
                    ],
                    'providentFund' => [
                        'id' => $sqlRow['id'],
                        'employeeAmount' => doubleval($sqlRow['employee_amount']),
                        'employerAmount' => doubleval($sqlRow['employer_amount']),
                        'rfiItems' => $rfiItems
                    ],
                    'loan' => [
                        'id' => null
                    ],
                    'description' => '\'' . $sqlRow['name'] . '\' Employee Contribution',
                    'autoCalculate' => $autoCalculate,
                    'units' => null,
                    'rate' => null,
                    'amount' => $employeeAmount,
                    'includeInNettPay' => false
                ];
            }

            // Add payslip item for employer provident fund contribution, if any
            if (doubleval($sqlRow['employer_amount']) > 0.009) {
                $payslip['items'][] = [
                    'id' => null,
                    'type' => [
                        'code' => '4002',
                        'unitCode' => 'FIXE'
                    ],
                    'category' => [
                        'code' => 'FBEN'
                    ],
                    'providentFund' => [
                        'id' => $sqlRow['id'],
                        'employeeAmount' => doubleval($sqlRow['employee_amount']),
                        'employerAmount' => doubleval($sqlRow['employer_amount']),
                        'rfiItems' => $rfiItems
                    ],
                    'loan' => [
                        'id' => null
                    ],
                    'description' => '\'' . $sqlRow['name'] . '\' Employer Contribution',
                    'autoCalculate' => $autoCalculate,
                    'units' => null,
                    'rate' => null,
                    'amount' => $employerAmount,
                    'includeInNettPay' => false
                ];
            }
        }

        // Load all loans for the employee, if any
        $sqlLoanQuery =
            'SELECT ' .
            'loans.id, ' .
            'description, ' .
            'loan_status_type_code, ' .
            'loan_interest_type_code, ' .
            'principal_amount, ' .
            'adjust_loan_amount, ' .
            'start_date, ' .
            'calculate_taxable_benefit ' .
            'FROM ' .
            'loans ' .
            'WHERE ' .
            'loans.loan_status_type_code = \'ACTI\' AND ' .
            'loans.start_date <= $1 AND ' .
            'loans.employee_id = $2 ' .
            'ORDER BY ' .
            'loans.start_date ASC, loans.id ASC;';
        $sqlLoanResult = $db->paramQuery($sqlLoanQuery, [
            $payslip['toDate'],
            $employeeId
        ]);
        if (!$sqlLoanResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        // For every employee loan
        while ($sqlLoanRow = $sqlLoanResult->fetchAssociative()) {
            // Get the loan history
            $sqlLoanHistoryQuery =
                'SELECT ' .
                'loan_history.total_payments, ' .
                'loan_history.interest_rate, ' .
                'loan_history.loan_capitalization_period_type_code, ' .
                'loan_history.capitalization_day ' .
                'FROM ' .
                'loan_history ' .
                'WHERE ' .
                'loan_history.loan_id = $1 ' .
                'ORDER BY ' .
                'loan_history.added_on DESC, loan_history.id DESC ' .
                'LIMIT 1;';
            $sqlLoanHistoryResult = $db->paramQuery($sqlLoanHistoryQuery, [$sqlLoanRow['id']]);
            if (!$sqlLoanHistoryResult->isValid()) {
                return ['ok' => false, 'error' => 'Database error.'];
            }
            $sqlLoanHistoryRow = $sqlLoanHistoryResult->fetchAssociative();

            // Get the loan payments
            $outstandingAmount = $sqlLoanRow['principal_amount'];
            $outstandingPayments = $sqlLoanHistoryRow['total_payments'];
            // $startDate = $sqlLoanRow['start_date'];
            $sqlLoanPaymentsQuery =
                'SELECT ' .
                'COUNT(CASE WHEN loan_payments.payslip_item_id IS NOT NULL THEN loan_payments.id ELSE NULL END) AS num_payments, ' .
                'SUM(loan_payments.interest_amount) AS total_interest, ' .
                'SUM(loan_payments.paid_amount) AS total_paid, ' .
                'MAX(loan_payments.paid_on) AS last_payment_date ' .
                'FROM ' .
                'loan_payments ' .
                'WHERE ' .
                'loan_payments.loan_id = $1 AND ' .
                'loan_payments.paid_on < $2;';
            $sqlLoanPaymentsResult = $db->paramQuery($sqlLoanPaymentsQuery, [
                $sqlLoanRow['id'],      // loan_id
                $payslip['toDate']      // paid_on
            ]);
            if (!$sqlLoanPaymentsResult->isValid()) {
                return ['ok' => false, 'error' => 'Database error.'];
            }

            // Re-calculate the oustanding loan amount and number of payments
            if ($sqlLoanPaymentsResult->getRowCount() > 0) {
                $sqlLoanPaymentsRow = $sqlLoanPaymentsResult->fetchAssociative();

                $outstandingAmount = $outstandingAmount - ($sqlLoanPaymentsRow['total_paid'] - $sqlLoanPaymentsRow['total_interest']);
                $outstandingPayments = $outstandingPayments - $sqlLoanPaymentsRow['num_payments'];
                // $startDate = $sqlLoanPaymentsRow['last_payment_date'];
            }

            // Adjust the outstanding amounts and payments by the amounts already paid in the payrun, if any
            if ($sqlLoanRow['id'] == $payslip['loanCalculation']['loanId']) {
                $outstandingAmount = $outstandingAmount - $payslip['loanCalculation']['totalLoanCapitalPaid'];
                $outstandingPayments = $outstandingPayments - $payslip['loanCalculation']['numLoanPaymentsMade'];
            };

            // Are there payments left?
            if (($outstandingPayments > 0) && ($outstandingAmount > 0.009)) {
                // Adjust the interest rates if it is a simple interest loan
                $officialInterestRate =  \PayslipUtil\getOfficialInterestRate(new DateTime($payslip['toDate']));
                $interestRate = $sqlLoanHistoryRow['interest_rate'];
                if ($sqlLoanRow['loan_interest_type_code'] === 'SIMP') {
                    $officialInterestRate = $officialInterestRate * ($sqlLoanHistoryRow['total_payments'] / $outstandingPayments);
                    $interestRate = $interestRate * ($sqlLoanHistoryRow['total_payments'] / $outstandingPayments);
                }

                // Calculate the official instalment amount
                $officialInstalmentAmount = \PayslipUtil\calculateLoanInstalment(
                    $sqlLoanRow['loan_interest_type_code'],
                    $payslip['taxPeriod']['type'],
                    $sqlLoanHistoryRow['loan_capitalization_period_type_code'],
                    $outstandingAmount,
                    $outstandingPayments,
                    $officialInterestRate
                );

                // Get the loan payment amortization details (we use the first payment number since we are 
                // recalculating the loan with the outstanding amount and number of payments)
                $loanAmortization = \PayslipUtil\getLoanPaymentAmortization(
                    1,
                    $sqlLoanRow['loan_interest_type_code'],
                    $payslip['taxPeriod']['type'],
                    $sqlLoanHistoryRow['loan_capitalization_period_type_code'],
                    $outstandingAmount,
                    $outstandingPayments,
                    $interestRate
                );
                $instalmentAmount = $loanAmortization['interest'] + $loanAmortization['capital'];

                // Add the employee loan item
                $payslip['items'][] = [
                    'id' => null,
                    'type' => [
                        'code' => '2008',
                        'unitCode' => 'FIXE'
                    ],
                    'category' => [
                        'code' => 'DEDU'
                    ],
                    'providentFund' => [
                        'id' => null,
                        'employeeAmount' => null,
                        'employerAmount' => null,
                        'rfiItems' => []
                    ],
                    'loan' => [
                        'id' => $sqlLoanRow['id'],
                        'paymentNum' => $outstandingPayments - 1,
                        'interestRate' => $sqlLoanHistoryRow['interest_rate'],
                        'interestAmount' => $loanAmortization['interest']
                    ],
                    'description' =>  '\'' . $sqlLoanRow['description'] . '\' Loan',
                    'autoCalculate' => true,
                    'units' => null,
                    'rate' => null,
                    'amount' => $instalmentAmount,
                    'includeInNettPay' => false
                ];

                // Add the fringe benefit item, if any
                if (((doubleval($officialInstalmentAmount) - doubleval($instalmentAmount)) > 0.009) &&
                    ($sqlLoanRow['calculate_taxable_benefit'])
                ) {
                    $payslip['items'][] = [
                        'id' => null,
                        'type' => [
                            'code' => '4004',
                            'unitCode' => 'FIXE'
                        ],
                        'category' => [
                            'code' => 'FBEN'
                        ],
                        'providentFund' => [
                            'id' => null,
                            'employeeAmount' => null,
                            'employerAmount' => null,
                            'rfiItems' => []
                        ],
                        'loan' => [
                            'id' => $sqlLoanRow['id']
                        ],
                        'description' => 'Low Interest or Interest Free Loan Taxable Benefit',
                        'autoCalculate' => true,
                        'units' => null,
                        'rate' => null,
                        'amount' => (doubleval($officialInstalmentAmount) - doubleval($instalmentAmount)),
                        'includeInNettPay' => false
                    ];
                }
            }
        }

        // Calculate the number of pay periods in the tax year
        $numPeriods = 0;
        if ($payslip['taxPeriod']['type'] === 'MONT') {
            $numPeriods = 12;
        } else if ($payslip['taxPeriod']['type'] === 'TWMO') {
            $numPeriods = 24;
        } else if ($payslip['taxPeriod']['type'] === 'WEEK') {
            // Get the payslip end date
            $taxYearEnd = new DateTime($payslip['toDate']);

            // Is the payslip end date after the close of the tax year?
            if (intval($taxYearEnd->format('n')) >= 3) {
                $taxYearEnd->modify('+1 year');
            }

            // Set the end of the tax year
            $taxYearEnd->setDate(intval($taxYearEnd->format('Y')), 3, 1);
            $taxYearEnd->modify('-1 day');

            // Get the number of payment periods in the specified tax year
            $numPeriods = \PayslipUtil\getWeeklyPayslipPeriod($taxYearEnd, new DateTime($payslip['toDate']), $payslip['employee']['paymentPeriodEndDay']);
            // $numPeriods = 52;
        } else if ($payslip['taxPeriod']['type'] === 'BWEE') {
            // Get the payslip end date
            $taxYearEnd = new DateTime($payslip['toDate']);

            // Is the payslip end date after the close of the tax year?
            if (intval($taxYearEnd->format('n')) >= 3) {
                $taxYearEnd->modify('+1 year');
            }

            // Set the end of the tax year
            $taxYearEnd->setDate(intval($taxYearEnd->format('Y')), 3, 1);
            $taxYearEnd->modify('-1 day');

            // Get the number of payment periods in the specified tax year
            $numPeriods = \PayslipUtil\getBiWeeklyPayslipPeriod($taxYearEnd, new DateTime($payslip['toDate']), $payslip['employee']['paymentPeriodEndDay']);
            // $numPeriods = 26;
        }

        // Is it the final payment period of the tax year?
        if ($payslip['taxPeriod']['number'] == $numPeriods) {
            // Add a payslip item for the tax corrrection
            $payslip['items'][] = [
                'id' => null,
                'type' => [
                    'code' => '2001',
                    'unitCode' => 'FIXE'
                ],
                'category' => [
                    'code' => 'DEDU'
                ],
                'providentFund' => [
                    'id' => null,
                    'employeeAmount' => null,
                    'employerAmount' => null,
                    'rfiItems' => []
                ],
                'loan' => [
                    'id' => null
                ],
                'description' => 'PAYE Correction',
                'autoCalculate' => true,
                'units' => null,
                'rate' => null,
                'amount' => 0.00,
                'includeInNettPay' => false
            ];
        }

        // Set the PAYE bonus calculation type code
        $payslip['payeBonusCalculationTypeCode'] = $payeBonusCalculationTypeCode;

        // Calculate the payslip items
        \PayslipUtil\calculatePayslipItems($payslip);

        return ['ok' => true, 'payslipItems' => $payslip['items']];
    }

    // @param $loanId                   The id of the loan for which to calculate the payment
    // @param $paymentPeriod            The payment period of the loan (WEEK or MONT)
    // @param $paymentDate              The date on which the loan payment will be made
    // @param $capitalPaidAdjustment    The amount with which the capital paid should be adjusted
    // @param $numPaymentsAdjustment    The amount with which the number of payments made should be adjusted
    private function calculateLoanPayment($db, $loanId, $paymentPeriod, $paymentDate, $capitalPaidAdjustment, $numPaymentsAdjustment)
    {
        // Get the loan details
        $sqlLoanQuery =
            'SELECT ' .
            'loans.id, ' .
            'description, ' .
            'loan_status_type_code, ' .
            'loan_interest_type_code, ' .
            'principal_amount, ' .
            'adjust_loan_amount, ' .
            'start_date ' .
            'FROM ' .
            'loans ' .
            'WHERE ' .
            'loans.id = $1 ' .
            'ORDER BY ' .
            'loans.start_date ASC, loans.id ASC;';
        $sqlLoanResult = $db->paramQuery($sqlLoanQuery, [
            $loanId
        ]);
        if (!$sqlLoanResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        if ($sqlLoanResult->getRowCount() !== 1) {
            return ['ok' => false, 'error' => 'Loan not found.'];
        }

        $sqlLoanRow = $sqlLoanResult->fetchAssociative();

        // Get the loan history
        $sqlLoanHistoryQuery =
            'SELECT ' .
            'loan_history.total_payments, ' .
            'loan_history.interest_rate, ' .
            'loan_history.loan_capitalization_period_type_code, ' .
            'loan_history.capitalization_day ' .
            'FROM ' .
            'loan_history ' .
            'WHERE ' .
            'loan_history.loan_id = $1 ' .
            'ORDER BY ' .
            'loan_history.added_on DESC, loan_history.id DESC ' .
            'LIMIT 1;';
        $sqlLoanHistoryResult = $db->paramQuery($sqlLoanHistoryQuery, [$sqlLoanRow['id']]);
        if (!$sqlLoanHistoryResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }
        $sqlLoanHistoryRow = $sqlLoanHistoryResult->fetchAssociative();

        // Get the loan payments
        $outstandingAmount = $sqlLoanRow['principal_amount'];
        $outstandingPayments = $sqlLoanHistoryRow['total_payments'];
        // $startDate = $sqlLoanRow['start_date'];
        $sqlLoanPaymentsQuery =
            'SELECT ' .
            'COUNT(CASE WHEN loan_payments.payslip_item_id IS NOT NULL THEN loan_payments.id ELSE NULL END) AS num_payments, ' .
            'SUM(loan_payments.interest_amount) AS total_interest, ' .
            'SUM(loan_payments.paid_amount) AS total_paid, ' .
            'MAX(loan_payments.paid_on) AS last_payment_date ' .
            'FROM ' .
            'loan_payments ' .
            'WHERE ' .
            'loan_payments.loan_id = $1;'; // AND ' .
        // 'loan_payments.paid_on < $2;';
        $sqlLoanPaymentsResult = $db->paramQuery($sqlLoanPaymentsQuery, [
            $sqlLoanRow['id'],      // loan_id
            // $paymentDate            // paid_on
        ]);
        if (!$sqlLoanPaymentsResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        // Re-calculate the oustanding loan amount and number of payments
        if ($sqlLoanPaymentsResult->getRowCount() > 0) {
            $sqlLoanPaymentsRow = $sqlLoanPaymentsResult->fetchAssociative();

            $outstandingAmount = $outstandingAmount - ($sqlLoanPaymentsRow['total_paid'] - $sqlLoanPaymentsRow['total_interest']);
            $outstandingPayments = $outstandingPayments - $sqlLoanPaymentsRow['num_payments'];
            // $startDate = $sqlLoanPaymentsRow['last_payment_date'];
        }

        // Adjust the outstanding amounts and payments by the amounts already paid in the payrun, if any
        $outstandingAmount = $outstandingAmount - $capitalPaidAdjustment;
        $outstandingPayments = $outstandingPayments - $numPaymentsAdjustment;

        // Are there payments left?
        if (($outstandingPayments > 0) && ($outstandingAmount > 0.009)) {
            // Adjust the interest rates if it is a simple interest loan
            $officialInterestRate =  \PayslipUtil\getOfficialInterestRate(new DateTime($paymentDate));
            $interestRate = $sqlLoanHistoryRow['interest_rate'];
            if ($sqlLoanRow['loan_interest_type_code'] === 'SIMP') {
                $officialInterestRate = $officialInterestRate * ($sqlLoanHistoryRow['total_payments'] / $outstandingPayments);
                $interestRate = $interestRate * ($sqlLoanHistoryRow['total_payments'] / $outstandingPayments);
            }

            // Calculate the official instalment amount
            $officialInstalmentAmount = \PayslipUtil\calculateLoanInstalment(
                $sqlLoanRow['loan_interest_type_code'],
                $paymentPeriod,
                $sqlLoanHistoryRow['loan_capitalization_period_type_code'],
                $outstandingAmount,
                $outstandingPayments,
                $officialInterestRate
            );

            // Get the loan payment amortization details (we use the first payment number since we are 
            // recalculating the loan with the outstanding amount and number of payments)
            $loanAmortization = \PayslipUtil\getLoanPaymentAmortization(
                1,
                $sqlLoanRow['loan_interest_type_code'],
                $paymentPeriod,
                $sqlLoanHistoryRow['loan_capitalization_period_type_code'],
                $outstandingAmount,
                $outstandingPayments,
                $interestRate
            );

            // Add the employee loan item
            $payment = [
                'id' => $sqlLoanRow['id'],
                'paymentNum' => $outstandingPayments - 1,
                'interestRate' => $sqlLoanHistoryRow['interest_rate'],
                'interestAmount' => $loanAmortization['interest'],
                'capitalAmount' => $loanAmortization['capital'],
                'instalmentAmount' => $loanAmortization['interest'] + $loanAmortization['capital'],
                'officialInstalmentAmount' =>  $officialInstalmentAmount
            ];
        }

        return ['ok' => true, 'payment' => $payment];
    }

    // Function to calculate the tax correction at the end of the financial year. 
    //
    // @param $employeeId               The id of the employee to calculate the payment for
    // @param $sarsYear                 The tax year for the final payment
    private function calculateTaxCorrection($db, $employeeId, $sarsYear, $generatedPayslips, $payeBonusCalculationTypeCode)
    {
        $paymentCode = 'MONTH';

        // Should tax corrections be calculated for the specified employee?
        $sqlQuery = 'SELECT enable_paye_correction, payment_period_code FROM employees WHERE id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $employeeId
        ]);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        if ($sqlResult->getRowCount() !== 1) {
            return ['ok' => false, 'error' => 'Unable to calculate year end tax payment. Employee not found.'];
        }

        $sqlRow = $sqlResult->fetchAssociative();
        if ($sqlRow['enable_paye_correction'] !== true) {
            return ['ok' => true, 'payment' => null];
        }

        // Use the generated payslips in the calculations
        $payslips = []; // $generatedPayslips;

        // Get payment period code for calculating correct taxable income
        $paymentCode = $sqlRow['payment_period_code'];
        // Set the payments per year depending on the payment period
        if ($paymentCode === 'WEEK') {
            $numPaymentsPerYear = 52;
        } else if ($paymentCode === 'BWEE') {
            $numPaymentsPerYear = 26;
        } else if ($paymentCode === 'TWMO') {
            $numPaymentsPerYear = 24;
        } else if ($paymentCode === 'MONT') {
            $numPaymentsPerYear = 12;
        }

        // Calculate the start and end date of the tax year
        $endDate = new DateTime($sarsYear . '-03-01');
        $endDate->setTime(23, 59, 59);
        $startDate = new DateTime($endDate->format('Y-m-d'));
        $startDate->modify('-1 year');
        $startDate->setTime(0, 0, 0);
        $endDate->modify('-1 day');

        // Calculate the payslip totals for the tax year
        $sqlQuery =
            'SELECT ' .
            'payslips.id AS payslip_id ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payruns ON payruns.id = payslips.payrun_id ' .
            'WHERE ' .
            // 'payruns.processed_on IS NOT NULL AND ' . 
            'payslips.employee_id = $1 AND ' .
            'payslips.to_date >= $2 AND ' .
            'payslips.to_date <= $3 AND ' .
            'payslips.status_code = \'ACTI\' ' .
            'ORDER BY ' .
            'payslips.to_date ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $employeeId,
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d')
        ]);

        // return ['ok' => false, 'error' => Util::parseParamQuery(
        //         $sqlQuery, [
        //             $employeeId,
        //             $startDate->format('Y-m-d'),
        //             $endDate->format('Y-m-d')
        //         ]
        //     )
        // ];

        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        // For every payslip found
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            // Get the specified payslip
            $result = $this->payslipToObject($db, $sqlRow['payslip_id']);
            if ($result['ok'] !== true) {
                return ['ok' => false, 'error' => $result['error']];
            }
            $payslip = $result['payslip'];

            // Has the payslip already been generated?
            $isGeneratedPayslip = false;
            for ($i = 0; $i < count($generatedPayslips); $i++) {
                // Was the payslip found?
                if (($generatedPayslips[$i]['employee']['id'] == $employeeId) && ($generatedPayslips[$i]['toDate'] == $payslip['toDate'])) {
                    // The payslip is one of the generated ones
                    $payslips[] = $generatedPayslips[$i];
                    $isGeneratedPayslip = true;
                    break;
                }
            }

            // Add the payslip to the array only if not already there and it's within the tax year
            if ($isGeneratedPayslip === false) {
                $payslips[] = $payslip;
            }
        }

        // Make provision for the generate payslip function where the last payslip has not been inserted into the payslip_items table
        if (count($payslips) < $numPaymentsPerYear) {
            $finalIndex = null;
            for ($i = 0; $i < count($payslips); $i++) {
                if ($payslips[$i]['taxPeriod']['number'] == $numPaymentsPerYear) {
                    $finalIndex = $i;
                    break;
                }
            }
            if ($finalIndex == null && count($generatedPayslips) == 1) {
                $payslips[] = $generatedPayslips[0];
            }
        }

        // Calculate the total PAYE and taxable income for all payslips
        $taxableIncomeTotal = 0.00;
        $payeTotal = 0.00;
        for ($i = 0; $i < count($payslips); $i++) {
            // Exclude all payslips outside the tax year period
            if (($payslips[$i]['toDate'] < $startDate->format('Y-m-d')) || ($payslips[$i]['toDate'] > $endDate->format('Y-m-d'))) continue;

            // Calculate PAYE total, if any
            for ($j = 0; $j < count($payslips[$i]['items']); $j++) {
                if (($payslips[$i]['items'][$j]['type']['code'] === '2000') /* && ($payslips[$i]['items'][$j]['autoCalculate'] == true) */) {
                    $payeTotal = $payeTotal + $payslips[$i]['items'][$j]['amount'];
                }
            }

            // Calculate the taxable income
            $payslips[$i]['payeBonusCalculationTypeCode'] = $payeBonusCalculationTypeCode;
            $payslipTotals = \PayslipUtil\calculatePayslipTotals($payslips[$i]);
            $taxableIncomeTotal = $taxableIncomeTotal + $payslipTotals['payeIncome'];
        }

        // Set the year end date to the last day of the last month of the tax year
        $yearEndDate = new DateTime($sarsYear . '-03-01');
        $yearEndDate->modify('-1 day');

        // return ['ok' => false, 'error' => ('# payslips: ' . count($payslips) . ', payeTotal: ' . $payeTotal)];
        // // return ['ok' => false, 'error' => json_encode($payslips)];

        // Get employee age for tax calculations of final payslip
        $sqlQuery =
            'SELECT ' .
            'EXTRACT(YEAR FROM age($1, employees.date_of_birth)) AS employee_age ' .
            'FROM ' .
            'employees ' .
            'WHERE ' .
            'employees.id = $2;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $yearEndDate->format('Y-m-d'),
            $employeeId
        ]);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        // Was a result found?
        $payment = 0.00;
        if ($sqlResult->getRowCount() === 1) {
            // Get the employee age
            $sqlRow = $sqlResult->fetchAssociative();
            $employeeAge = $sqlRow['employee_age'];

            // Check if employees has been employed for the full year
            // if (count($payslips) < $numPaymentsPerYear) {
            // $taxableIncomeTotal = (($taxableIncomeTotal / count($payslips)) * $numPaymentsPerYear);
            // }
            // 2025-04-24 Ray King edit divide by zero issue - enable user to create more than just 1 month payrun
            $cntPayslips = count($payslips);
            // if ($cntPayslips <= 0) {
            //     $cntPayslips = 1;
            // }
            //if (count($payslips) < $numPaymentsPerYear) {

            if ($cntPayslips < $numPaymentsPerYear) {
                if ($cntPayslips > 0) {
                    $taxableIncomeTotal = (($taxableIncomeTotal / $cntPayslips) * $numPaymentsPerYear);
                } else {
                    $taxableIncomeTotal = ($taxableIncomeTotal * $numPaymentsPerYear);
                }
            }

            // Calculate the total PAYE for the year
            $paye = \PayslipUtil\calculatePaye($yearEndDate, $employeeAge, $taxableIncomeTotal);

            if (count($payslips) < $numPaymentsPerYear) {
                $paye = (($paye / $numPaymentsPerYear) * count($payslips));
            }

            // Subtract the amount of PAYE already paid
            $payment = $paye - $payeTotal;
        }

        // Do not allow cent corrections
        if (($payment >= -0.99) && ($payment <= 0.99)) $payment = 0.00;

        // Fix -0.00 issue
        if (($payment > -0.01) && ($payment < 0.01)) $payment = 0.00;

        // Return the result
        return ['ok' => true, 'payment' => $payment];
    }

    private function calculatePayeOverDeductionCorrection($db, $employeeId, $pID, $sarsYear, $generatedPayslips)
    {
        // Use the generated payslips in the calculations
        $payslips = []; // $generatedPayslips;
        //$OverDeductionCredits = [];
        $NewODC = [];
        $overDeductionDebits = [];
        // Calculate the start and end date of the tax year
        $endDate = new DateTime($sarsYear . '-03-01');
        $endDate->setTime(23, 59, 59);
        $startDate = new DateTime($endDate->format('Y-m-d'));
        $startDate->modify('-1 year');
        $startDate->setTime(0, 0, 0);
        $endDate->modify('-1 day');

        // Calculate the payslip totals for the tax year
        #LEFT JOIN: Combines the left tables selected record with all of its matching records in the right table.
        #Left Joins the payslips table with the payruns table using the selected payslip_id;
        #It returns all records where the employeeID, start_date,end_date, status code matches with the provided information.
        $sqlQuery =
            'SELECT ' .
            'payslips.id AS payslip_id ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payruns ON payruns.id = payslips.payrun_id ' .
            'WHERE ' .
            'payslips.employee_id = $1 AND ' .
            'payslips.to_date >= $2 AND ' .
            'payslips.to_date <= $3 AND ' .
            'payslips.status_code = \'ACTI\' ' .
            'ORDER BY ' .
            'payslips.to_date ASC;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $employeeId,
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d')
        ]);
        # After storing the query results it now performs validation (Checks if sqlResult is null).
        # Function stored in:  php\modules\pgsql\PostgresResult.php
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        // For every payslip found
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            // Get the specified payslip
            $result = $this->payslipToObject($db, $sqlRow['payslip_id']);
            if ($result['ok'] !== true) {
                return ['ok' => false, 'error' => $result['error']];
            }
            $payslip = $result['payslip'];

            // Has the payslip already been generated?
            $isGeneratedPayslip = false;
            for ($i = 0; $i < count($generatedPayslips); $i++) {
                // Was the payslip found?
                if (($generatedPayslips[$i]['employee']['id'] == $employeeId) && ($generatedPayslips[$i]['toDate'] == $payslip['toDate'])) {
                    // The payslip is one of the generated ones
                    $payslips[] = $generatedPayslips[$i];

                    if ($generatedPayslips[$i]['id'] == $pID) {

                        $balanceResults = $this->calculateOverDeductionBalance($db, $employeeId, $sarsYear, $generatedPayslips[$i]['toDate']);
                        $NewODC[$pID] = $balanceResults['availableBalance'];
                        //$OverDeductionCredits[$pID] = 0;
                        $overDeductionDebits[$pID] = 0;
                        #Loops through each payslip item and retrieves the Over deduction and Over deduction Debit
                        foreach ($generatedPayslips[$i]['items'] as $item) {
                            //   if ($item['type']['code'] === '2001' && $item['description'] === 'PAYE Over Deduction') {
                            //      $OverDeductionCredits[$pID] = $item['amount'];
                            //   }
                            if ($item['type']['code'] === '2010' && $item['description'] === 'PAYE OD Debit') {
                                $overDeductionDebits[$pID] = $item['amount'];
                            }
                        }
                    }
                    $isGeneratedPayslip = true;
                    break;
                }
            }

            // Add the payslip to the array only if not already there and it's within the tax year
            if ($isGeneratedPayslip === false) {
                $payslips[] = $payslip;
            }
        }

        // Return the result
        // return ['ok' => true, 'overDeductionAmount' => $OverDeductionCredits,'overDeductionDebits' => $overDeductionDebits,'newODC'=>$NewODC];
        return ['ok' => true, 'overDeductionDebits' => $overDeductionDebits, 'newODC' => $NewODC];
    }

    // Over Deduction Credit Balance db query and calculation logic
    // Used as part of calculation of running balance to display in 'Use PAYE Over Deduction Credit'-pop-up
    private function calculateOverDeductionBalance($db, $employeeId, $sarsYear, $toDate, $excludePayrunId = null)
    {
        $sql = "
            SELECT
                SUM(CASE WHEN pi.payslip_item_type_code = '2001'
                        AND pi.description = 'PAYE Over Deduction'
                        THEN pi.total ELSE 0 END) AS total_credit,
                SUM(CASE WHEN pi.payslip_item_type_code = '2010'
                        THEN pi.total ELSE 0 END) AS total_debit
            FROM payslip_items pi
            JOIN payslips p
                ON p.id = pi.payslip_id
            WHERE
                p.employee_id = $1
                AND p.sars_year = $2
                AND p.to_date < $3
                AND p.status_code = 'ACTI'
        ";

        $params = [$employeeId, $sarsYear, $toDate];

        // Exclude current payrun to avoid including the current payrun's data if saved and only include current payrun data in memory.
        if ($excludePayrunId !== null) {
            $sql .= " AND p.payrun_id <> $4 ";
            $params[] = $excludePayrunId;
        }

        $sqlResult = $db->paramQuery($sql, $params);

        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        $row = $sqlResult->fetchAssociative();

        $credit = $row['total_credit'] ?? 0;
        $debit  = $row['total_debit'] ?? 0;

        return [
            'ok' => true,
            'availableBalance' => (float)$credit - (float)$debit
        ];
    }

    // Function to calculate the PAYE using the tax averaging method.
    //
    // @param $employeeId                       The id of the employee to calculate the payment for
    // @param $endDate                          The the end date for the tax payment (text string in format 'CCYY-MM-DD')
    // @param $generatedPayslips                Payslips that have been generated, but not yet saved 
    // @param $payeBonusCalculationTypeCode     The PAYE bonus calculation method ('ACCU' for accurate, 'STAN' for standard)
    private function calculateAverageTaxPayment($db, $employeeId, $endDate, $generatedPayslips, $payeBonusCalculationTypeCode)
    {
        // Reset the tax liability for all generated payslips
        for ($i = 0; $i < count($generatedPayslips); $i++) {
            // Find the tax liability
            $payeIndex = null;
            for ($j = 0; $j < count($generatedPayslips[$i]['items']); $j++) {
                if (($generatedPayslips[$i]['items'][$j]['type']['code'] === '2000') && ($generatedPayslips[$i]['items'][$j]['autoCalculate'] == true)) {
                    $payeIndex = $j;
                    break;
                }
            }

            // Was the tax liability found
            if ($payeIndex !== null) {
                // Reset the PAYE amount so that it can be recalculated
                $generatedPayslips[$i]['items'][$payeIndex]['amount'] = null;
            }
        }

        // Use the generated payslips in the calculations
        $payslips = $generatedPayslips;

        // Set the start date to the beginning of the SARS tax year
        $calculationDate = new DateTime($endDate);
        $calculationDate->setTime(23, 59, 59);
        $startDate = new DateTime($calculationDate->format('Y') . '-03-01');

        // Make sure we remain in the current tax year
        if (intval($calculationDate->format('n')) < 3) {
            $startDate->modify('-1 year');
        }
        $startDate->setTime(0, 0, 0);
        $taxYear = $calculationDate->format('Y');

        // Get all the payslips for the current tax year
        $sqlQuery =
            'SELECT ' .
            'payslips.id AS payslip_id, ' .
            'payruns.processed_on AS payrun_processed_on ' .
            'FROM ' .
            'payslips ' .
            'LEFT JOIN ' .
            'payruns ON payruns.id = payslips.payrun_id ' .
            'WHERE ' .
            // 'payruns.processed_on IS NOT NULL AND ' . 
            'payslips.employee_id = $1 AND ' .
            'payslips.to_date >= $2 AND ' .
            'payslips.to_date <= $3 AND ' .
            'payslips.status_code = \'ACTI\' ' .
            'ORDER BY ' .
            'payslips.to_date;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $employeeId,
            $startDate->format('Y-m-d'),
            $endDate
        ]);

        // return ['ok' => false, 'error' => Util::parseParamQuery(
        //         $sqlQuery, [
        //             $employeeId,
        //             $startDate->format('Y-m-d'),
        //             $endDate
        //         ]
        //     )
        // ];

        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        $numPeriodsWorked = 0;
        while ($sqlRow = $sqlResult->fetchAssociative()) {
            // Determine if the payslip's payrun has already been processed
            $payrunIsProcessed = true;
            if ($sqlRow['payrun_processed_on'] === null) {
                $payrunIsProcessed = false;
            }

            // Count the number of paylsips for the given tax year
            $numPeriodsWorked = $numPeriodsWorked + 1;

            // Get the specified payslip
            $result = $this->payslipToObject($db, $sqlRow['payslip_id']);
            if ($result['ok'] !== true) {
                return ['ok' => false, 'error' => $result['error']];
            }
            $payslip = $result['payslip'];

            // Has the payslip already been generated?
            $generatedPayslipIndex = null;
            for ($i = 0; $i < count($payslips); $i++) {
                // Was the payslip found?
                if (($payslips[$i]['employee']['id'] == $employeeId) && ($payslips[$i]['toDate'] == $payslip['toDate'])) {
                    // The payslip is one of the generated ones
                    $generatedPayslipIndex = $i;
                    break;
                }
            }

            // Was the payrun not processed?
            if ($payrunIsProcessed !== true) {
                // Find the tax liability
                $payeItemIndex = null;
                for ($j = 0; $j < count($payslip['items']); $j++) {
                    if (($payslip['items'][$j]['type']['code'] === '2000') && ($payslip['items'][$j]['autoCalculate'] == true)) {
                        $payeItemIndex = $j;
                        break;
                    }
                }

                // Was the tax liability found
                if ($payeItemIndex !== null) {
                    // Reset the PAYE amount so that it can be recalculated
                    $payslip['items'][$payeItemIndex]['amount'] = null;
                }
            } else {
                // Replace the generated payslip with the processed one
                if ($generatedPayslipIndex !== null) {
                    $payslips[$generatedPayslipIndex] = $payslip;
                }
            }

            // Add the payslip to the array only if not already there
            if ($generatedPayslipIndex === null) {
                $payslips[] = $payslip;
            }
        }

        // Make certain all payslips are sorted by to date
        array_multisort(
            array_column($payslips, 'toDate'),
            SORT_ASC,
            SORT_STRING | SORT_FLAG_CASE,
            $payslips
        );

        // For every given payslip
        $taxableIncomeTotal = 0.00;
        $onceOffIncomeTotal = 0.00;
        $ytdTaxLiability = 0.00;
        $periodMultiplier = 0;
        $taxLiability = 0.00;
        $payslipPeriod = 0;
        for ($i = 0; $i < count($payslips); $i++) {
            // Caclulate only until the specified date
            if ($payslips[$i]['toDate'] > $endDate) break;

            // Skip payslips outside of the tax year
            if (($payslips[$i]['toDate'] < $startDate->format('Y-m-d')) || ($payslips[$i]['toDate'] > $endDate)) continue;

            // Get the payslip end date
            $taxYearEnd = new DateTime($payslips[$i]['toDate']);

            // Is the payslip end date after the close of the tax year?
            if (intval($taxYearEnd->format('n')) >= 3) {
                $taxYearEnd->modify('+1 year');
            }

            // Set the end of the tax year
            $taxYearEnd->setDate(intval($taxYearEnd->format('Y')), 3, 1);
            $taxYearEnd->modify('-1 day');

            // Are we in a diffrent tax year?
            if ($taxYear != $taxYearEnd->format('Y')) {
                // Reset the totals
                $taxableIncomeTotal = 0.00;
                $onceOffIncomeTotal = 0.00;
                $ytdTaxLiability = 0.00;
                $periodMultiplier = 0;
                $taxLiability = 0.00;

                // Reset the paylsip period
                $payslipPeriod = 0;

                // Remember the current tax year
                $taxYear = $taxYearEnd->format('Y');
            }

            // NOTE: 

            // Any irregular income (i.e., once-off or annual payments should be excluded from the taxable income). 
            // Tax on irregular income should be calculated separately and added to the total of the tax
            // for regular income. Modify the calculatePayslipTotals to get separate totals for regular and
            // irregular income.

            // Get the taxable income total
            $payslips[$i]['payeBonusCalculationTypeCode'] = $payeBonusCalculationTypeCode;
            $payslipTotals = \PayslipUtil\calculatePayslipTotals($payslips[$i]);
            $taxableIncomeTotal = $taxableIncomeTotal + $payslipTotals['payeIncome'];
            $onceOffIncome = $payslipTotals['totalOnceOffIncome'];
            $onceOffIncomeTotal = $onceOffIncomeTotal + $onceOffIncome;

            // Calculate the number of pay periods in the tax year
            $periodMultiplier = 0;
            if ($payslips[$i]['taxPeriod']['type'] === 'MONT') {
                $periodMultiplier = 12;
            } else if ($payslips[$i]['taxPeriod']['type'] === 'TWMO') {
                $periodMultiplier = 24;
            } else if ($payslips[$i]['taxPeriod']['type'] === 'WEEK') {
                // Get the number of payment periods in the specified tax year
                $periodMultiplier = \PayslipUtil\getWeeklyPayslipPeriod($taxYearEnd, new DateTime($payslips[$i]['toDate']), $payslips[$i]['employee']['paymentPeriodEndDay']);
                // $periodMultiplier = 52;
            } else if ($payslips[$i]['taxPeriod']['type'] === 'BWEE') {
                // Get the number of payment periods in the specified tax year
                $periodMultiplier = \PayslipUtil\getBiWeeklyPayslipPeriod($taxYearEnd, new DateTime($payslips[$i]['toDate']), $payslips[$i]['employee']['paymentPeriodEndDay']);
                // $periodMultiplier = 26;
            }

            // Get the payslip period
            $payslipPeriod = null;
            if ($payslips[$i]['taxPeriod']['type'] === 'MONT') {
                // Get employee employment_start_date from employees
                $empQuery =
                    'SELECT ' .
                    'employees.employment_start_date ' .
                    'FROM ' .
                    'employees ' .
                    'WHERE ' .
                    'employees.id = $1;';
                $empResult = $db->paramQuery($empQuery, [
                    $employeeId
                ]);
                if (!$empResult->isValid()) {
                    return ['ok' => false, 'error' => 'Database error.'];
                }

                $empRow = $empResult->fetchAssociative();

                $employmentDate = new DateTime($empRow['employment_start_date']);

                if ($employmentDate > $startDate) {
                    $payslipPeriod = \PayslipUtil\getMonthlyPayslipPeriodNewEmployee(new DateTime($payslips[$i]['toDate']), new DateTime($empRow['employment_start_date']));
                } else {
                    $payslipPeriod = \PayslipUtil\getMonthlyPayslipPeriod(new DateTime($payslips[$i]['toDate']));
                }
                // file_put_contents('php://stderr', print_r(("\n" . '$payslipPeriod: ' . $payslipPeriod), TRUE));
            } else if ($payslips[$i]['taxPeriod']['type'] === 'TWMO') {
                $payslipPeriod = $payslips[$i]['taxPeriod']['number'];
            } else if ($payslips[$i]['taxPeriod']['type'] === 'WEEK') {
                $payslipPeriod = \PayslipUtil\getWeeklyPayslipPeriod(new DateTime($payslips[$i]['toDate']), new DateTime($payslips[$i]['toDate']), $payslips[$i]['employee']['paymentPeriodEndDay']);
                // file_put_contents('php://stderr', print_r(("\n" . '$payslipPeriod: ' . $payslipPeriod), TRUE));
            } else if ($payslips[$i]['taxPeriod']['type'] === 'BWEE') {
                $payslipPeriod = \PayslipUtil\getBiWeeklyPayslipPeriod(new DateTime($payslips[$i]['toDate']), new DateTime($payslips[$i]['toDate']), $payslips[$i]['employee']['paymentPeriodEndDay']);
                // file_put_contents('php://stderr', print_r(("\n" . '$payslipPeriod: ' . $payslipPeriod), TRUE));
            }

            // Find the tax liability
            $payeIndex = null;
            for ($j = 0; $j < count($payslips[$i]['items']); $j++) {
                if (($payslips[$i]['items'][$j]['type']['code'] === '2000') && ($payslips[$i]['items'][$j]['autoCalculate'] == false)) {
                    $payeIndex = $j;
                    break;
                }
            }

            // Check if there is no tax liability
            $hasTaxLiability = ($payeIndex == null ? false : true);
            if ($payeIndex == null) {
                for ($j = 0; $j < count($payslips[$i]['items']); $j++) {
                    if ($payslips[$i]['items'][$j]['type']['code'] === '2000') {
                        $hasTaxLiability = true;
                        break;
                    }
                }
            }

            // Is there a tax liability?
            // $onceOffTaxLiability = 0;
            $taxLiability = 0;
            if ($hasTaxLiability) {
                // Calculate the tax liablility
                if (($payeIndex !== null) && ($payslips[$i]['items'][$payeIndex]['amount'] !== null)) {
                    $taxLiability = $payslips[$i]['items'][$payeIndex]['amount'];
                } else {
                    // Should once-off amounts be calculated accurately?
                    if ($payeBonusCalculationTypeCode === 'ACCU') {
                        // 
                        // NOTE: 
                        //
                        // The following code is used to calculate annual payments separate from other income but 
                        // it produces results differing from Simple Pay's calculations for the periods following
                        // the annual payment. If you do not treat annual payments seperately it produces a result
                        // different than Simply Pay for the period in which the annual payment is made, but the 
                        // following months are consistent with the tax averaging method results in general.

                        // 2025-05-15 Ray King
                        //int $periodsWorked, int $totalPeriods, float $ytdTaxableIncome, float $ytdTaxLiability

                        // Calculate PAYE using the averaging method
                        $taxLiability = \PayslipUtil\calculateAveragePaye(
                            new DateTime($payslips[$i]['toDate']),
                            $payslips[$i]['employee']['age'],
                            $payslipPeriod, // $i + 1 // Number of periods worked
                            $periodMultiplier,
                            ($taxableIncomeTotal - $onceOffIncome),
                            $ytdTaxLiability
                        );

                        // Was there once-off income on the particular payslip?
                        if ($onceOffIncome > 0.009) {
                            // Add PAYE for irregular (once-off income)
                            $projectedYearlyIncome = (($taxableIncomeTotal - $onceOffIncome) / ($payslipPeriod)) * $periodMultiplier;

                            // Calculate the projected tax
                            $projectedTax = \PayslipUtil\calculatePaye(
                                new DateTime($payslips[$i]['toDate']),
                                $payslips[$i]['employee']['age'],
                                $projectedYearlyIncome
                            );

                            // Calculate the once-off tax
                            $onceOffTax = \PayslipUtil\calculatePaye(
                                new DateTime($payslips[$i]['toDate']),
                                $payslips[$i]['employee']['age'],
                                ($projectedYearlyIncome + $onceOffIncome)
                            );

                            // Add the tax liability
                            $onceOffTaxLiability = ($onceOffTax - $projectedTax);
                            $taxLiability = $taxLiability + $onceOffTaxLiability;
                        }
                    } else {
                        // Calculate PAYE using the averaging method
                        $taxLiability = \PayslipUtil\calculateAveragePaye(
                            new DateTime($payslips[$i]['toDate']),
                            $payslips[$i]['employee']['age'],
                            $payslipPeriod, // $i + 1 // Number of periods worked
                            $periodMultiplier,
                            $taxableIncomeTotal,
                            $ytdTaxLiability
                        );
                    }
                }
            }

            // if( $payslipPeriod == 3 ) {
            //     return ['ok' => false, 'error' => (
            //         'taxLiability: ' . ($taxLiability /*+ $onceOfftaxLonceOffTaxLiabilityiability*/) . ' |<br> ' .
            //         'ytdTaxLiability: ' . $ytdTaxLiability . ' |<br> ' .
            //         'taxableIncomeTotal: ' . $taxableIncomeTotal . ' |<br> ' .
            //         'onceOffIncome: ' . $onceOffIncome
            //     )];
            // }

            // Calculate the total tax liability thus far
            if ($taxLiability > 0.009) {
                $ytdTaxLiability = $ytdTaxLiability + $taxLiability;
            } else {
                $taxLiability = 0;
            }
        }

        // Return the result
        return ['ok' => true, 'payment' => ($taxLiability)];
    }

    public function downloadImportTemplate($data, $user, $db)
    {
        // Set content type header
        header('Content-Type: application/json');

        // Set default parameter values
        $defaults = [];
        Json::copy($defaults, $data);

        // Validate data.
        $validationResult = Json::validate($data, [
            // Required parameters
            'format' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        // Set csv by default
        $filename = 'payroll_import_template.csv';
        $realFileName =  'payroll_import_template.csv';
        $mimeType = 'text/csv';

        // Set xlsx format if specified
        if ($data['format'] === 'XLSX') {
            $filename = 'payroll_import_template.xlsx';
            $realFileName =  'payroll_import_template.xlsx';
            $mimeType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }

        // Check if media data folder exists
        if (!file_exists(CONF_MEDIA_DIR)) {
            echo (json_encode(['ok' => false, 'error' => 'No media directory found. Please contact support.']));
            return false;
        }

        // Check if templates folder exists
        if (!file_exists(CONF_CLIENT_DOWNLOAD_DIR)) {
            echo (json_encode(['ok' => false, 'error' => 'File does not exist. Please contact support']));
            return false;
        }

        $resourcePath = realpath(CONF_CLIENT_DOWNLOAD_DIR . $realFileName);
        header('Content-Length: ' . filesize($resourcePath));
        header('Content-Type: ' . $mimeType);
        header('Cache-Control: cache, max-age=31536000');
        header('Content-Disposition: attachment; filename="' . $filename . '";');
        ob_clean();   // discard any data in the output buffer (if possible)
        flush();      // flush headers (if possible)
        readfile($resourcePath);
        return true;
    }

    public function import($data, $user, $db)
    {
        /****************************************
                Default parameter Validation
         ****************************************/

        # Sets the content type that will be returned by the function.
        header('Content-Type: application/json');

        # Validates the parameters passed to this function.
        $defaults = [];
        Json::copy($defaults, $data);
        $validationResult = Json::validate($data, [
            'updateEmployees' => ['type' => Json::TYPE_BOOL, 'required' => true, 'nullable' => false],
            'departmentId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => true],
            'startDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
            'endDate' => ['type' => Json::TYPE_DATE, 'required' => true, 'nullable' => false],
            'description' => ['type' => Json::TYPE_NON_EMPTY_STRING, 'required' => true, 'nullable' => false]
        ]);

        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        # Checks if the file has been uploaded
        if (!isset($_FILES['document'])) {
            die(json_encode(['ok' => false, 'error' => 'No import file received']));
        }

        # Checks the file's extenstion: .csv or .xlsx
        $extensionCheck = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
        if ($extensionCheck !== 'csv' && $extensionCheck !== 'xlsx') {
            echo (json_encode(['ok' => false, 'error' => 'Files of this type (' . pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION) . ') cannot be imported.']));
            return false;
        }

        # Checks if the file meets all the requirements.
        if ($_FILES['document']['error'] === 1) {
            echo (json_encode(['ok' => false, 'error' => 'The uploaded file exceeds the maximum upload file size.']));
            return false;
        } else if ($_FILES['document']['error'] === 2) {
            echo (json_encode(['ok' => false, 'error' => 'The uploaded file exceeds the max file size directive that was specified in the HTML form.']));
            return false;
        } else if ($_FILES['document']['error'] === 3) {
            echo (json_encode(['ok' => false, 'error' => 'The uploaded file was only partially uploaded.']));
            return false;
        } else if ($_FILES['document']['error'] === 4) {
            echo (json_encode(['ok' => false, 'error' => 'No file was uploaded.']));
            return false;
        } else if ($_FILES['document']['error'] === 6) {
            echo (json_encode(['ok' => false, 'error' => 'Missing a temporary folder.']));
            return false;
        } else if ($_FILES['document']['error'] === 7) {
            echo (json_encode(['ok' => false, 'error' => 'Failed to write file to disk.']));
            return false;
        } else if ($_FILES['document']['error'] === 8) {
            echo (json_encode(['ok' => false, 'error' => 'PHP extension stopped the file upload.']));
            return false;
        }

        /****************************************
                Temp folder creation
         ****************************************/

        # Create a random folder in the temp directory
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $charactersLength = strlen($characters);
        $destDir = '';
        for ($i = 0; $i < 32; $i++) {
            $destDir = $destDir . $characters[rand(0, $charactersLength - 1)];
        }
        $destDir = CONF_TEMP_DIR . $destDir;

        # Checks if the temp folder was succesfully created.
        if (!file_exists($destDir)) {
            mkdir($destDir, 0777, true);
        }

        # Save the uploaded file to the temp folder.
        $localFile = $destDir . '/import_employees.' . $extensionCheck;
        $result = move_uploaded_file($_FILES['document']['tmp_name'], $localFile);
        if ($result !== true) {
            echo (json_encode(['ok' => false, 'error' => 'Unable to move uploaded file.']));
            return false;
        }
        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);

        /****************************************
                File heading validation
         ****************************************/

        # Set the headings for csv file
        $headings = array(
            'Employee Number',
            'Employee Name',
            'ID Number',
            'Job Title',
            'Department',
            'Payment Period From',
            'Payment Period To',
            'Bank Account',
            'Hourly Rate',
            'Basic Salary',
            'Normal Hours Worked',
            'Overtime 1.5 Hours',
            'Overtime 2.0 Hours',
            'Paid Leave',
            'Sick Leave',
            'Leave Paid Out',
            'Advance Deductions',
            'Other Deductions',
            'Equipment',
            'Transport',
            'Admin Fee',
            'PAYE',
            'UIF Contributions',
            'Total Earnings',
            'Total Deductions',
            'Net Pay'
        );

        $exceptions = [];

        # Open the file and read the first line to detect the line separator
        $handler = fopen($localFile, "r");
        $line = fgets($handler, 2048);
        $lineSperator = ";";
        if (str_contains($line, ",")) {
            $lineSperator = ",";
        }

        # Checks if the columns mathces the array header count.
        $maxColNum = count(explode($lineSperator, $line));
        if ($maxColNum !== count($headings)) {
            echo (json_encode(['ok' => false, 'error' => 'Invalid number of columns in import file.']));
            return false;
        }

        # We start the transaction and set all of the tables involved to exclusive mode.
        $db->startTransaction();
        $db->paramQuery('LOCK TABLE payruns IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payslip_items IN ACCESS EXCLUSIVE MODE', []);
        $db->paramQuery('LOCK TABLE payslips IN ACCESS EXCLUSIVE MODE', []);

        /****************************************
                Payrun import section
         ****************************************/

        # Set the default variables
        $departmentId = $data['departmentId'];
        $startDate = new DateTime($data['startDate']);
        $endDate = new DateTime($data['endDate']);
        $userData = System::getUserData();

        # Check that the start date is before the end date
        if ($endDate < $startDate) {
            echo (json_encode(['ok' => false, 'error' => 'The payrun\'s end date can\'t be before it\'s start date.']));
            return false;
        }

        # Add the payrun to the database
        $sqlQuery =
            'INSERT INTO ' .
            'payruns ( ' .
            'description, ' .
            'from_date, ' .
            'to_date, ' .
            'department_id, ' .
            'created_on, ' .
            'processed_on, ' .
            'created_by_user_id ' .
            ') ' .
            'VALUES ( ' .
            '$1, $2, $3, $4, $5, $6, $7 ' .
            ') ' .
            'RETURNING id;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $data['description'],   // description
            $data['startDate'],     // from_date
            $data['endDate'],       // to_date
            $data['departmentId'],  // department_id
            date('Y-m-d', time()),  // created_on
            null,                   // processed_on
            $userData['id']         // created_by_user_id
        ]);

        if (!$sqlResult->isValid()) {
            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
            return false;
        }
        $sqlRow = $sqlResult->fetchAssociative();
        $payrunId = $sqlRow['id'];

        /****************************************
            Clean, Validate, transform csv file
         ****************************************/

        # Loads the data from the import file into the PayrunImportData objects.
        # We start at row 0 and rewind to the top of the page. Then we loop through each row of data where is is cleaned and transformed.
        $row = 0;
        $payruns = [];
        rewind($handler);
        while (($rowData = fgetcsv($handler, 2048, $lineSperator, '"', '\\')) !== FALSE) {

            # Checks the number of employees in the company.
            Util::checkCompanyEmployeeLimit($db);
            # Skips the header row of the csv file.
            if ($row == 0) {
                $row++;
                continue;
            }
            $row++;
            set_time_limit(600);

            # Create the object to hold all the payrun data. 
            $payrunImportData = new PayrunImportData();
            $payruns[] = $payrunImportData;

            # Load the payrun data from the csv file into the object. 
            AssignPayrunImportData::load($payrunImportData, $rowData);

            # Validate the payrun data. 
            $payrunImportValidator = new PayrunImportValidator($db, $payrunImportData, $user);
            $payrunImportValidator->validate($row, $exceptions);
            $payrunImportValidator->checkDuplicates($row, $payruns, $exceptions);
            if ((count($exceptions) > 0) && ($exceptions['0']['isCritical'] == true)) {
                echo (json_encode(['ok' => false, 'error' => $exceptions[0]['description'] . ' Row ' . $exceptions[0]['row'] . ', Column  ' . $exceptions[0]['column']]));
                return false;
            }

            #Clean the data before persisting to the database 
            $transformData = new TransformPayrunImportData($payrunImportData, $db);
            $transformData->apply();

            /****************************************
                   Payslip Import section
             ****************************************/

            # Loads the PAYE Calculation method for the company
            $sqlQuery = 'SELECT paye_calculation_type_code, paye_bonus_calculation_type_code FROM company_details ORDER BY id DESC LIMIT 1; ';
            $sqlResult = $db->paramQuery($sqlQuery, []);
            if (!$sqlResult->isValid()) {
                echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                return false;
            }
            if ($sqlResult->getRowCount() !== 1) {
                echo (json_encode(['ok' => false, 'error' => 'Company details not found.']));
                return false;
            }
            $sqlRow = $sqlResult->fetchAssociative();
            $payeCalculationTypeCode = $sqlRow['paye_calculation_type_code'];
            $payeBonusCalculationTypeCode = $sqlRow['paye_bonus_calculation_type_code'];

            # Create the payslip for each employee row.
            $result = $this->createImportedPayslip($db, $payeCalculationTypeCode, $payeBonusCalculationTypeCode, $departmentId, $payrunImportData);
            if ($result['ok'] !== true) {
                echo (json_encode(['ok' => false, 'error' => $result['error']]));
                return false;
            }

            # Add the payslips (and their items) to the database
            $payslips = $result['payslips'];
            for ($j = 0; $j < count($payslips); $j++) {

                $sqlQuery =
                    'INSERT INTO ' .
                    'payslips ( ' .
                    'payrun_id, ' .
                    'employee_id, ' .
                    'period, ' .
                    'sars_year, ' .
                    'from_date, ' .
                    'to_date, ' .
                    'status_code, ' .
                    'payment_period_code, ' .
                    'payment_period_end_day, ' .
                    'paye_calculation_type_code, ' .
                    'paye_bonus_calculation_type_code ' .
                    ') ' .
                    'VALUES ( ' .
                    '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11 ' .
                    ') ' .
                    'RETURNING id;';
                $sqlResult = $db->paramQuery($sqlQuery, [
                    $payrunId,                              // payrun_id
                    $payslips[$j]['employee']['id'],        // employee_id
                    $payslips[$j]['taxPeriod']['number'],   // period
                    $payslips[$j]['taxPeriod']['taxYear'],  // sars_year
                    $payslips[$j]['fromDate'],              // from_date
                    $payslips[$j]['toDate'],                // to_date
                    'ACTI',                                 // status_code
                    $payslips[$j]['taxPeriod']['type'],     // payment_period_code
                    $payslips[$j]['employee']['paymentPeriodEndDay'], // payment_period_end_day
                    $payeCalculationTypeCode,               // paye_calculation_type_code
                    $payeBonusCalculationTypeCode           // paye_bonus_calculation_type_code
                ]);

                if (!$sqlResult->isValid()) {
                    echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                    return false;
                }

                $sqlRow = $sqlResult->fetchAssociative();
                $payslipId = $sqlRow['id'];

                #Add the payslip items to the database
                for ($k = 0; $k < count($payslips[$j]['items']); $k++) {

                    # Set the accrual date, if any, for the payslip item
                    $accrualDate = null;
                    if (isset($payslips[$j]['items'][$k]['accrualDate'])) {
                        $accrualDate = $payslips[$j]['items'][$k]['accrualDate'];
                    }

                    # Calculate the payslip item total
                    $total = null;
                    if ($payslips[$j]['items'][$k]['rate'] !== null) {
                        if ($payslips[$j]['items'][$k]['units'] !== null) {
                            $total = $payslips[$j]['items'][$k]['rate'] *
                                $payslips[$j]['items'][$k]['units'];
                        }
                    } else if ($payslips[$j]['items'][$k]['amount'] !== null) {
                        $total = $payslips[$j]['items'][$k]['amount'];
                    }

                    $sqlQuery =
                        'INSERT INTO ' .
                        'payslip_items ( ' .
                        'payslip_id, ' .
                        'payslip_item_type_code, ' .
                        'description, ' .
                        'accrual_date, ' .
                        'auto_calculate, ' .
                        'units, ' .
                        'rate, ' .
                        'total, ' .
                        'provident_fund_id, ' .
                        'include_in_nett_pay ' .
                        ') ' .
                        'VALUES ( ' .
                        '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10 ' .
                        ') ' .
                        'RETURNING id;';
                    $sqlResult = $db->paramQuery($sqlQuery, [
                        $payslipId,                                         // payslip_id
                        $payslips[$j]['items'][$k]['type']['code'],         // payslip_item_type_code
                        $payslips[$j]['items'][$k]['description'],          // description
                        $accrualDate,                                       // accrual_date
                        $payslips[$j]['items'][$k]['autoCalculate'],        // auto_calculate
                        $payslips[$j]['items'][$k]['units'],                // units
                        $payslips[$j]['items'][$k]['rate'],                 // rate
                        $total,                                             // total
                        $payslips[$j]['items'][$k]['providentFund']['id'],  // provident_fund_id
                        $payslips[$j]['items'][$k]['includeInNettPay']      // include_in_nett_pay
                    ]);
                    if (!$sqlResult->isValid()) {
                        echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                        return false;
                    }
                    $sqlRow = $sqlResult->fetchAssociative();
                    $payslipItemId = $sqlRow['id'];

                    # Add loan payments, if any
                    if (($payslips[$j]['items'][$k]['type']['code'] === '2008') && ($payslips[$j]['items'][$k]['loan']['id'] !== null)) {
                        # Add the loan payment to the table
                        $sqlQuery =
                            'INSERT INTO ' .
                            'loan_payments ( ' .
                            'loan_id, ' .
                            'interest_rate, ' .
                            'interest_amount, ' .
                            'paid_amount, ' .
                            'paid_on, ' .
                            'payslip_item_id, ' .
                            'added_by_user_id ' .
                            ') ' .
                            'VALUES ( ' .
                            '$1, $2, $3, $4, $5, $6, $7 ' .
                            ');';
                        $sqlResult = $db->paramQuery($sqlQuery, [
                            $payslips[$j]['items'][$k]['loan']['id'],               // loan_id
                            $payslips[$j]['items'][$k]['loan']['interestRate'],     // interest_rate
                            $payslips[$j]['items'][$k]['loan']['interestAmount'],   // interest_amount
                            $total,                                                 // paid_amount
                            $payslips[$j]['toDate'],                                // paid_on
                            $payslipItemId,                                         // payslip_item_id
                            null                                                    // added_by_user_id
                        ]);
                        if (!$sqlResult->isValid()) {
                            echo (json_encode(['ok' => false, 'error' => 'Database error.']));
                            return false;
                        }
                    }
                }
            }
        }

        #Close and Commit SQL transaction
        $db->commitTransaction();

        # Close the file handeler reading the csv file.
        fclose($handler);

        # Remove the uploaded csv file from the temp folder
        unlink($localFile);

        # Delete the temp folder
        rmdir($destDir);
        unset($payruns);
        echo (json_encode(['ok' => true]));
        return true;
    }

    public function getImportExceptionList($data, $user, $db)
    {
        # Set content type header
        header('Content-Type: application/json');

        /*******************************
          Default values and validation
         *******************************/

        $defaults = [];
        Json::copy($defaults, $data);
        $validationResult = Json::validate($data, []);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        /*******************************
          CSV/XLSX file validation
         *******************************/

        # Checks if the csv or xlsx file has been uploaded.
        if (!isset($_FILES['document'])) {
            die(json_encode(['ok' => false, 'error' => 'No import file received']));
        }

        # Checks the file extension: .csv or .xlsx
        $extensionCheck = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
        if ($extensionCheck !== 'csv' && $extensionCheck !== 'xlsx') {
            echo (json_encode(['ok' => false, 'error' => 'Files of this type (' . pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION) . ') cannot be imported.']));
            return false;
        }

        # Validating the upload file against requirements.
        if ($_FILES['document']['error'] === 1) {
            echo (json_encode(['ok' => false, 'error' => 'The uploaded file exceeds the maximum upload file size.']));
            return false;
        } else if ($_FILES['document']['error'] === 2) {
            echo (json_encode(['ok' => false, 'error' => 'The uploaded file exceeds the max file size directive that was specified in the HTML form.']));
            return false;
        } else if ($_FILES['document']['error'] === 3) {
            echo (json_encode(['ok' => false, 'error' => 'The uploaded file was only partially uploaded.']));
            return false;
        } else if ($_FILES['document']['error'] === 4) {
            echo (json_encode(['ok' => false, 'error' => 'No file was uploaded.']));
            return false;
        } else if ($_FILES['document']['error'] === 6) {
            echo (json_encode(['ok' => false, 'error' => 'Missing a temporary folder.']));
            return false;
        } else if ($_FILES['document']['error'] === 7) {
            echo (json_encode(['ok' => false, 'error' => 'Failed to write file to disk.']));
            return false;
        } else if ($_FILES['document']['error'] === 8) {
            echo (json_encode(['ok' => false, 'error' => 'PHP extension stopped the file upload.']));
            return false;
        }

        # Stores the headings of the csv/xlsx file. 
        $headings = array(
            'Employee Number',
            'Employee Name',
            'ID Number',
            'Job Title',
            'Department',
            'Payment Period From',
            'Payment Period To',
            'Bank Account',
            'Hourly Rate',
            'Basic Salary',
            'Normal Hours Worked',
            'Overtime 1.5 Hours',
            'Overtime 2.0 Hours',
            'Paid Leave',
            'Sick Leave',
            'Leave Paid Out',
            'Advance Deductions',
            'Other Deductions',
            'Equipment',
            'Transport',
            'Admin Fee',
            'PAYE',
            'UIF Contributions',
            'Total Earnings',
            'Total Deductions',
            'Net Pay'
        );

        /*****************************************
           Temp folder creation and storing file
         ******************************************/

        # Creates a temporary directory.
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $charactersLength = strlen($characters);
        $destDir = '';
        for ($i = 0; $i < 32; $i++) {
            $destDir = $destDir . $characters[rand(0, $charactersLength - 1)];
        }
        $destDir = CONF_TEMP_DIR . $destDir;

        # Checks if the directory was created.
        if (!file_exists($destDir)) {
            mkdir($destDir, 0777, true);
        }

        # Stores the uploaded file in the temp directory.
        $localFile = $destDir . '/import_payrun.' . $extensionCheck;
        $result = move_uploaded_file($_FILES['document']['tmp_name'], $localFile);
        if ($result !== true) {
            echo (json_encode(['ok' => false, 'error' => 'Unable to move uploaded file.']));
            return false;
        }
        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);

        /*******************************
            file headers validations
         *******************************/


        # Now we open and read the file, counting the headings to see if it mathes the header array.
        $exceptions = [];
        $importCount = 0;
        $updateCount = 0;
        $handler = fopen($localFile, "r");
        $line = fgets($handler, 2048);
        $lineSperator = ";";
        if (str_contains($line, ",")) {
            $lineSperator = ",";
        }
        $maxColNum = count(explode($lineSperator, $line));
        if ($maxColNum !== count($headings)) {
            // Add an exception
            $exceptions[] = [
                'isCritical' => true,
                'column' => null,
                'row' => null,
                'value' => $maxColNum . '',
                'expectedValue' => count($headings) . '',
                'description' => 'Invalid number of columns in import file',
                'fullDescription' =>
                'The number of columns in the import file (' . $maxColNum . ') ' .
                    'does not match the number of columns required (' . count($headings) . ')'
            ];
        }
        rewind($handler);

        # The headdings are extracted from the file, we the loop through the headings, clean them, and check of it matches
        # the headdings in the header array.
        $headingColumns = explode($lineSperator, fgets($handler, 2048));
        for ($col = 0; $col <= $maxColNum - 1; $col++) {

            if ($col > count($headings)) {
                break;
            }
            $headingColumn = $headingColumns[$col];

            if (isset($headingColumn)) {
                $headingColumn = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $headingColumn);
                $headingColumn = str_replace("\"", "", $headingColumn);
            }

            if ($headingColumn !== $headings[$col]) {
                $exceptions[] = [
                    'isCritical' => true,
                    'column' => ($col +  1),
                    'row' => 1,
                    'value' => $headingColumn,
                    'expectedValue' => $headings[$col],
                    'description' => 'Unexpected column heading',
                    'fullDescription' =>
                    'The heading of column ' . ($col + 1) . ' (\'' . $headingColumn . '\') ' .
                        'does not match the required heading (\'' . $headings[$col] . '\')'
                ];
            }
        }

        # Here we extract the rows from the file, loop through them and validate them.
        $row = 0;
        rewind($handler);
        while (($rowData = fgetcsv($handler, 2048, $lineSperator, '"', '\\')) !== FALSE) {
            # Step1 - skip the header row
            if ($row == 0) {
                $row++;
                continue;
            }
            $row++;

            # Step2 - Create a new payrun import data object and store the headings in an array.
            $payrunImportData = new PayrunImportData();
            $payruns[] = $payrunImportData;
            # Step3 - Insert the file row data into the payrun import data object
            AssignPayrunImportData::load($payrunImportData, $rowData);
            # Step4 - Validate the payrun import data object
            $payrunImportValidator = new PayrunImportValidator($db, $payrunImportData, $user);
            $payrunImportValidator->validate($row, $exceptions);
            $payrunImportValidator->checkDuplicates($row, $payruns, $exceptions);
            # Checks if the imported payslips belong to existing employees.
            if ($payrunImportValidator->doesEmployeeExist()) {
                $importCount += 1;
            } else {
                $skippedCount += 1;
            }
        }
        fclose($handler);
        array_multisort(
            array_column($exceptions, 'isCritical'),
            SORT_DESC,
            SORT_NATURAL | SORT_FLAG_CASE,
            array_column($exceptions, 'row'),
            SORT_ASC,
            SORT_NUMERIC,
            array_column($exceptions, 'column'),
            SORT_ASC,
            SORT_NUMERIC,
            $exceptions
        );
        # Remove the file used for importing spend
        unlink($localFile);
        # Delete the temp folder
        rmdir($destDir);
        unset($employees);
        echo (json_encode(['ok' => true, 'exceptions' => $exceptions, 'updateCount' => $skippedCount, 'importCount' => $importCount]));
        return true;
    }

    // @param $data             The request data
    // @param $report           Name The name of the report
    // @param $headers          The report fieldnames
    private function writeReport($data, $reportName, $headers)
    {
        //set format
        $formatType = 'xls';

        if (isset($data['format']) && $data['format'] !== '') {
            if (in_array($data['format'], array('xls', 'csv', 'xlsx'))) {
                $formatType = trim($data['format']);
            }
            if ($formatType == 'xlsx' || $formatType == 'xls') {
                $formatType = 'xlsx';
            }
        }

        // Create the file name for the report
        $fileName = $reportName . '_' . date('Ymd') . '.' . $formatType;

        $writer = null;
        if ($formatType == 'xlsx') {
            $writer = WriterEntityFactory::createXLSXWriter();
        } else {
            $writer = WriterEntityFactory::createCSVWriter();
        }
        $writer->openToBrowser($fileName);

        //wirte headers
        foreach ($headers as $header) {
            $writer->addRow(WriterEntityFactory::createRowFromArray($header, null));
        }

        return $writer;
    }

    // Build and send the selected payrun's structured payslips to the Spendl wallet API.
    //
    // Required Parameters
    //  payrunId        The processed payrun whose active, subscribed payslips to load
    //
    // Returns one response result per opted-in employee for display in the frontend grid.
    public function walletApiCaller($data, $user, $db)
    {
        header('Content-Type: application/json');

        # Validates the provided payrunId.
        $defaults = [];
        Json::copy($defaults, $data);
        $validationResult = Json::validate($data, [
            'payrunId' => ['type' => Json::TYPE_INT, 'required' => true, 'nullable' => false]
        ]);
        if ($validationResult !== true) {
            echo (json_encode(['ok' => false, 'error' => $validationResult]));
            return false;
        }

        # Checks if a company exists.
        if (!isset($user['companyId']) || $user['companyId'] === null) {
            echo (json_encode(['ok' => false, 'error' => 'No company is selected.']));
            return false;
        }

        # Calls the method to build the JSON wallet payloads.
        $payrunId = $data['payrunId'];
        $payloadResult = $this->buildWalletPayloads($payrunId, (int)$user['companyId'], $db);
        if ($payloadResult['ok'] !== true) {
            $this->logSpendlApiEvent('payloads.error', $payloadResult);
            echo (json_encode($payloadResult));
            return false;
        }

        $this->logSpendlApiEvent('payloads.created', [
            'payrunId' => $payrunId,
            'count' => count($payloadResult['payloads']),
            'payloads' => $payloadResult['payloads']
        ]);

        # Checks if any employee opted to send their payslips to spendl
        if (count($payloadResult['payloads']) === 0) {
            $batchResult = [
                'ok' => true,
                'payrunId' => $payrunId,
                'summary' => [
                    'total' => 0,
                    'successful' => 0,
                    'failed' => 0
                ],
                'results' => []
            ];
            $this->logSpendlApiEvent('batch.complete', $batchResult);
            echo (json_encode($batchResult));
            return true;
        }

        # Loads spendl's API infromation(api_url, api_key, api_secrets).
        $spendlConfiguration = $this->getSpendlApiConfiguration();
        if ($spendlConfiguration['ok'] !== true) {
            $this->logSpendlApiEvent('configuration.error', $spendlConfiguration);
            echo (json_encode($spendlConfiguration));
            return false;
        }
        $this->logSpendlApiEvent('configuration.loaded', [
            'baseUrl' => $spendlConfiguration['baseUrl'],
            'authenticationMode' => $spendlConfiguration['apiSecret'] === '' ? 'pre_issued_access_token' : 'api_key_secret',
            'apiKeyConfigured' => $spendlConfiguration['apiKey'] !== '',
            'apiSecretConfigured' => $spendlConfiguration['apiSecret'] !== '',
            'accessTokenConfigured' => $spendlConfiguration['accessToken'] !== ''
        ]);

        # Authenticate an employee as a spendle user once for the complete payrun send operation.
        $tokenResult = $this->requestSpendlAccessToken($spendlConfiguration);
        if ($tokenResult['ok'] !== true) {
            $this->logSpendlApiEvent('authentication.error', $tokenResult);
            echo (json_encode($tokenResult));
            return false;
        }
        $this->logSpendlApiEvent('authentication.ready', [
            'preIssued' => isset($tokenResult['preIssued']) && $tokenResult['preIssued'] === true,
            'expiresIn' => isset($tokenResult['expiresIn']) ? $tokenResult['expiresIn'] : null
        ]);

        $accessToken = $tokenResult['accessToken'];
        $deliveryResults = [];
        $successfulDeliveries = 0;
        $failedDeliveries = 0;
        $pdfContext = null;

        # Each payslip is sent separately because every payload has its own idempotency key and response.
        foreach ($payloadResult['payloads'] as $walletPayload) {

            # Local identifiers are kept outside the payload sent to Spendl so the response can be linked to PayAccSys records.
            $payload = $walletPayload['payload'];

            # Sends the Json payload to spendle and return the status result.
            $requestResult = $this->sendSpendlPayslip($spendlConfiguration['baseUrl'], $accessToken, $payload);

            # A token can expire while a large payrun is being sent. Refresh it once and retry only this payslip.
            if (
                $spendlConfiguration['apiSecret'] !== '' &&
                $requestResult['httpStatus'] === 401 &&
                $this->getSpendlErrorType($requestResult) === 'INVALID_TOKEN'
            ) {
                $tokenResult = $this->requestSpendlAccessToken($spendlConfiguration);
                if ($tokenResult['ok'] === true) {
                    $accessToken = $tokenResult['accessToken'];
                    $requestResult = $this->sendSpendlPayslip($spendlConfiguration['baseUrl'], $accessToken, $payload);
                }
            }

            # Formats the send request response into a structured delivery result.
            $deliveryResult = $this->formatSpendlDeliveryResult($payload, $requestResult);

            # Save the Spendl user returned by the first successful match for future payslip deliveries.
            if ($deliveryResult['ok'] === true) {
                $spendlUserResult = $this->storeSpendlUserId(
                    (int)$walletPayload['employeeId'],
                    $payload['recipient']['spendlUserId'],
                    $deliveryResult['spendlUserId'],
                    $db
                );
                if ($spendlUserResult['ok'] !== true) {
                    $deliveryResult['ok'] = false;
                    $deliveryResult['status'] = 'failed';
                    $deliveryResult['errorType'] = 'SPENDL_USER_STORAGE_ERROR';
                    $deliveryResult['error'] = $spendlUserResult['error'];
                }
            }

            # Stores every structured payslip API result, including failed requests, before continuing to the next employee.
            $historyResult = $this->storeWalletHistory((int)$payrunId, (int)$walletPayload['payslipId'], (int)$walletPayload['employeeId'], $payload, $requestResult, $deliveryResult, $db);
            if ($historyResult['ok'] !== true) {
                $deliveryResult['ok'] = false;
                $deliveryResult['status'] = 'failed';
                $deliveryResult['errorType'] = 'HISTORY_STORAGE_ERROR';
                $deliveryResult['error'] = $historyResult['error'];
            } else if ($deliveryResult['ok'] === true) {
                $structuredStatus = strtolower(trim((string)$deliveryResult['status']));

                # An idempotent replay can already be delivered. In that case Spendl does not need the document again.
                if ($structuredStatus === 'delivered') {
                    $deliveryResult['document'] = [
                        'ok' => true,
                        'status' => 'delivered',
                        'skipped' => true,
                        'reason' => 'Spendl already reports this payslip as delivered.'
                    ];
                } else if ($structuredStatus !== 'awaiting_document') {
                    $deliveryResult['ok'] = false;
                    $deliveryResult['status'] = 'failed';
                    $deliveryResult['errorType'] = 'INVALID_DOCUMENT_STATUS';
                    $deliveryResult['error'] = 'Spendl did not return an awaiting_document status for the payslip.';
                } else if ($deliveryResult['payslipId'] === null || trim((string)$deliveryResult['payslipId']) === '') {
                    $deliveryResult['ok'] = false;
                    $deliveryResult['status'] = 'failed';
                    $deliveryResult['errorType'] = 'MISSING_SPENDL_PAYSLIP_ID';
                    $deliveryResult['error'] = 'Spendl did not return the payslip ID required for the document upload.';
                } else {
                    # Template and company presentation data are shared by every PDF in this payrun.
                    if ($pdfContext === null) {
                        $pdfContext = $this->loadWalletPayslipPdfContext($db);
                    }

                    if ($pdfContext['ok'] !== true) {
                        $this->logSpendlApiEvent('document.preparation_error', [
                            'payslipId' => $walletPayload['payslipId'],
                            'error' => $pdfContext['error']
                        ]);
                        $documentRequestResult = [
                            'transportOk' => false,
                            'httpStatus' => 0,
                            'response' => null,
                            'error' => $pdfContext['error']
                        ];
                        $documentResult = $this->formatSpendlDocumentResult(
                            $documentRequestResult,
                            'PDF_GENERATION_ERROR'
                        );
                    } else {
                        $pdfResult = $this->generateWalletPayslipPdf(
                            (int)$walletPayload['payslipId'],
                            $pdfContext,
                            $user,
                            $db
                        );

                        if ($pdfResult['ok'] !== true) {
                            $this->logSpendlApiEvent('document.preparation_error', [
                                'payslipId' => $walletPayload['payslipId'],
                                'error' => $pdfResult['error']
                            ]);
                            $documentRequestResult = [
                                'transportOk' => false,
                                'httpStatus' => 0,
                                'response' => null,
                                'error' => $pdfResult['error']
                            ];
                            $documentResult = $this->formatSpendlDocumentResult(
                                $documentRequestResult,
                                'PDF_GENERATION_ERROR'
                            );
                        } else {
                            $this->logSpendlApiEvent('document.created', [
                                'payslipId' => $walletPayload['payslipId'],
                                'fileName' => $pdfResult['fileName'],
                                'mimeType' => 'application/pdf',
                                'fileSize' => $pdfResult['fileSize']
                            ]);
                            try {
                                $documentRequestResult = $this->sendSpendlPayslipDocument(
                                    $spendlConfiguration['baseUrl'],
                                    $accessToken,
                                    (string)$deliveryResult['payslipId'],
                                    $pdfResult['path']
                                );

                                # Refresh an expired token once and retry the same PDF without regenerating it.
                                if (
                                    $spendlConfiguration['apiSecret'] !== '' &&
                                    $documentRequestResult['httpStatus'] === 401 &&
                                    $this->getSpendlErrorType($documentRequestResult) === 'INVALID_TOKEN'
                                ) {
                                    $tokenResult = $this->requestSpendlAccessToken($spendlConfiguration);
                                    if ($tokenResult['ok'] === true) {
                                        $accessToken = $tokenResult['accessToken'];
                                        $documentRequestResult = $this->sendSpendlPayslipDocument(
                                            $spendlConfiguration['baseUrl'],
                                            $accessToken,
                                            (string)$deliveryResult['payslipId'],
                                            $pdfResult['path']
                                        );
                                    }
                                }

                                $documentResult = $this->formatSpendlDocumentResult(
                                    $documentRequestResult,
                                    'DOCUMENT_UPLOAD_ERROR'
                                );
                            } finally {
                                $this->cleanupWalletPayslipPdf($pdfResult);
                            }
                        }
                    }

                    $documentHistoryResult = $this->storeWalletDocumentResult(
                        (int)$historyResult['walletHistoryId'],
                        $documentRequestResult,
                        $documentResult,
                        $db
                    );
                    if ($documentHistoryResult['ok'] !== true) {
                        $documentResult['ok'] = false;
                        $documentResult['status'] = 'failed';
                        $documentResult['errorType'] = 'DOCUMENT_HISTORY_STORAGE_ERROR';
                        $documentResult['error'] = $documentHistoryResult['error'];
                    }

                    $deliveryResult['document'] = $documentResult;
                    $deliveryResult['ok'] = $documentResult['ok'];
                    $deliveryResult['status'] = $documentResult['status'];
                    if ($documentResult['ok'] !== true) {
                        $deliveryResult['errorType'] = $documentResult['errorType'];
                        $deliveryResult['error'] = $documentResult['error'];
                    }
                }
            }

            $deliveryResults[] = $deliveryResult;

            if ($deliveryResult['ok'] === true) {
                $successfulDeliveries++;
            } else {
                $failedDeliveries++;
            }
        }

        $batchResult = [
            'ok' => true,
            'payrunId' => $payrunId,
            'summary' => [
                'total' => count($deliveryResults),
                'successful' => $successfulDeliveries,
                'failed' => $failedDeliveries
            ],
            'results' => $deliveryResults
        ];
        $this->logSpendlApiEvent('batch.complete', $batchResult);
        echo (json_encode($batchResult));
        return true;
    }

    // Loads the payrun data and returns the structured Spendl payslip payloads.
    private function buildWalletPayloads(int $payrunId, int $companyId, $db): array
    {
        # Confirm that the payrun exists and has been processed before building wallet payloads.
        $sqlQuery = 'SELECT id, processed_on FROM payruns WHERE id = $1;';
        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        # Checks if the payrun was found
        if ($sqlResult->getRowCount() !== 1) {
            return ['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' not found.'];
        }

        # Checks if the payrun is proccessed
        $payrunRow = $sqlResult->fetchAssociative();
        if ($payrunRow['processed_on'] === null) {
            return ['ok' => false, 'error' => 'Payrun \'' . $payrunId . '\' has not yet been processed.'];
        }

        # Load the employer details required by every structured payslip request.
        $sqlQuery = 'SELECT name, registration_number, paye_reference_number FROM company_details ORDER BY id DESC LIMIT 1;';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        if ($sqlResult->getRowCount() !== 1) {
            return ['ok' => false, 'error' => 'Company details not found.'];
        }

        $companyRow = $sqlResult->fetchAssociative();

        # The selected company schema is loaded from the session company ID before this controller runs.
        # Build a stable, header-safe company identifier from that company's name and registration number.
        $companyName = trim((string)$companyRow['name']);
        $companyRegistrationNumber = trim((string)$companyRow['registration_number']);
        if ($companyName === '' || $companyRegistrationNumber === '') {
            return ['ok' => false, 'error' => 'Company name and registration number are required for Spendl delivery.'];
        }

        $companyIdentifier = preg_replace(
            '/[^A-Za-z0-9._-]+/',
            '-',
            $companyName . '-' . $companyRegistrationNumber
        );
        $companyIdentifier = trim((string)$companyIdentifier, '-');
        if ($companyIdentifier === '') {
            return ['ok' => false, 'error' => 'Unable to build the Spendl company identifier.'];
        }

        /******************************************************
          Retrieving Employee, Payslip & Subscription Details
         ******************************************************/

        # Load only active payslips belonging to employees who are currently opted in.
        $sqlQuery =
            'SELECT ' .
            'payslips.id, ' .
            'payslips.payrun_id, ' .
            'payslips.employee_id, ' .
            'payslips.period, ' .
            'payslips.from_date, ' .
            'payslips.to_date, ' .
            'payslips.payment_period_code, ' .
            'employees.code AS employee_code, ' .
            'employees.email_address, ' .
            'employees.id_number, ' .
            'employees.payment_day, ' .
            'employees.bwee_custom_pped, ' .
            'employees.bwee_custom_payment_day, ' .
            'employees.first_period_end, ' .
            'employees.first_period_payment_day, ' .
            'employees.second_period_end, ' .
            'employees.second_period_payment_day, ' .
            'wallet_subscriptions.updated_on, ' .
            'wallet_subscriptions.spendl_user_id ' .
            'FROM payslips ' .
            'INNER JOIN employees ON employees.id = payslips.employee_id ' .
            'INNER JOIN wallet_subscriptions ON wallet_subscriptions.employee_id = employees.id ' .
            'WHERE payslips.payrun_id = $1 ' .
            'AND payslips.status_code = \'ACTI\' ' .
            'AND wallet_subscriptions.subscribed IS TRUE ' .
            'ORDER BY payslips.employee_id ASC, payslips.id ASC;';
        $payslipResult = $db->paramQuery($sqlQuery, [$payrunId]);
        if (!$payslipResult->isValid()) {
            return ['ok' => false, 'error' => 'Database error.'];
        }

        /*********************************
               Building payment dates
         *********************************/

        $payloads = [];
        $utcTimezone = new DateTimeZone('UTC');

        # Loops through all of the payslips int the payrun.
        while ($payslipRow = $payslipResult->fetchAssociative()) {

            # Check if the payslip has an invalid period date.
            try {
                $periodEndDate = new DateTime($payslipRow['to_date']);
            } catch (Exception $exception) {
                return ['ok' => false, 'error' => 'Invalid period end date for payslip \'' . $payslipRow['id'] . '\'.'];
            }

            # Determine paydate based on payment period code.
            $payDate = null;
            $paymentPeriodCode = $payslipRow['payment_period_code'];
            if ($paymentPeriodCode === 'WEEK') {
                if ($payslipRow['payment_day'] === null) {
                    return ['ok' => false, 'error' => 'Payment day not configured for payslip \'' . $payslipRow['id'] . '\'.'];
                }

                $paymentDay = (int)$payslipRow['payment_day'];
                if ($paymentDay < 0 || $paymentDay > 6) {
                    return ['ok' => false, 'error' => 'Invalid weekly payment day for payslip \'' . $payslipRow['id'] . '\'.'];
                }

                $payDate = clone $periodEndDate;
                $daysUntilPayment = ($paymentDay - (int)$payDate->format('w') + 7) % 7;
                if ($daysUntilPayment > 0) {
                    $payDate->modify('+' . $daysUntilPayment . ' days');
                }
            } else if ($paymentPeriodCode === 'BWEE') {
                if ($payslipRow['bwee_custom_pped'] !== null && $payslipRow['bwee_custom_payment_day'] !== null) {
                    try {
                        $payDate = new DateTime($payslipRow['bwee_custom_payment_day']);
                    } catch (Exception $exception) {
                        return ['ok' => false, 'error' => 'Invalid custom biweekly payment date for payslip \'' . $payslipRow['id'] . '\'.'];
                    }

                    # Custom biweekly payment dates repeat every 14 days. Select the first configured payment date that is on or after this payslip's period end.
                    while ($payDate < $periodEndDate) {
                        $payDate->modify('+14 days');
                    }
                    while (true) {
                        $previousPayDate = clone $payDate;
                        $previousPayDate->modify('-14 days');
                        if ($previousPayDate < $periodEndDate) {
                            break;
                        }
                        $payDate = $previousPayDate;
                    }
                } else {
                    if ($payslipRow['payment_day'] === null) {
                        return ['ok' => false, 'error' => 'Payment day not configured for payslip \'' . $payslipRow['id'] . '\'.'];
                    }

                    $paymentDay = (int)$payslipRow['payment_day'];
                    if ($paymentDay < 0 || $paymentDay > 6) {
                        return ['ok' => false, 'error' => 'Invalid biweekly payment day for payslip \'' . $payslipRow['id'] . '\'.'];
                    }

                    $payDate = clone $periodEndDate;
                    $daysUntilPayment = ($paymentDay - (int)$payDate->format('w') + 7) % 7;
                    if ($daysUntilPayment > 0) {
                        $payDate->modify('+' . $daysUntilPayment . ' days');
                    }
                }
            } else if ($paymentPeriodCode === 'MONT') {
                if ($payslipRow['payment_day'] === null) {
                    return ['ok' => false, 'error' => 'Payment day not configured for payslip \'' . $payslipRow['id'] . '\'.'];
                }

                $paymentDay = (int)$payslipRow['payment_day'];
                if ($paymentDay < 0 || $paymentDay > 28) {
                    return ['ok' => false, 'error' => 'Invalid monthly payment day for payslip \'' . $payslipRow['id'] . '\'.'];
                }

                $payDate = clone $periodEndDate;
                if ($paymentDay === 0) {
                    $payDate->modify('last day of this month');
                } else {
                    $payDate->setDate(
                        (int)$periodEndDate->format('Y'),
                        (int)$periodEndDate->format('m'),
                        $paymentDay
                    );
                }
            } else if ($paymentPeriodCode === 'TWMO') {

                $isFirstPeriod = ((int)$payslipRow['period'] % 2) === 1;
                $paymentDay = $isFirstPeriod ? $payslipRow['first_period_payment_day'] : $payslipRow['second_period_payment_day'];
                if ($paymentDay === null) {
                    return ['ok' => false, 'error' => 'Twice-monthly payment day not configured for payslip \'' . $payslipRow['id'] . '\'.'];
                }

                $paymentDay = (int)$paymentDay;
                if ($paymentDay < 0 || $paymentDay > 28) {
                    return ['ok' => false, 'error' => 'Invalid twice-monthly payment day for payslip \'' . $payslipRow['id'] . '\'.'];
                }

                $payDate = clone $periodEndDate;
                if ($paymentDay === 0) {
                    $payDate->modify('last day of this month');
                } else {
                    $payDate->setDate((int)$periodEndDate->format('Y'), (int)$periodEndDate->format('m'), $paymentDay);
                }
            } else {
                return [
                    'ok' => false,
                    'error' => 'Unsupported payment period \'' . $paymentPeriodCode . '\' for payslip \'' . $payslipRow['id'] . '\'.'
                ];
            }

            if ($payslipRow['updated_on'] === null || trim($payslipRow['updated_on']) === '') {
                return [
                    'ok' => false,
                    'error' => 'Wallet subscription date not configured for employee \'' . $payslipRow['employee_id'] . '\'.'
                ];
            }

            try {
                $consentDate = new DateTime($payslipRow['updated_on'], $utcTimezone);
                $consentDate->setTimezone($utcTimezone);
            } catch (Exception $exception) {
                return [
                    'ok' => false,
                    'error' => 'Invalid wallet subscription date for employee \'' . $payslipRow['employee_id'] . '\'.'
                ];
            }

            # Load and classify the payslip items required by the current Spendl payload.
            $itemQuery =
                'SELECT ' .
                'payslip_items.payslip_item_type_code, ' .
                'payslip_item_types.payslip_category_code, ' .
                'payslip_items.description, ' .
                'payslip_items.units, ' .
                'payslip_items.rate, ' .
                'payslip_items.total, ' .
                'payslip_items.include_in_nett_pay ' .
                'FROM payslip_items ' .
                'INNER JOIN payslip_item_types ' .
                'ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
                'WHERE payslip_items.payslip_id = $1 ' .
                'ORDER BY payslip_items.id ASC;';
            $itemResult = $db->paramQuery($itemQuery, [$payslipRow['id']]);
            if (!$itemResult->isValid()) {
                return ['ok' => false, 'error' => 'Database error.'];
            }

            $earnings = [];
            $deductions = [];
            $employerContributions = [];
            $grossPay = 0;
            $totalDeductions = 0;

            while ($itemRow = $itemResult->fetchAssociative()) {
                if ($itemRow['total'] === null) {
                    continue;
                }

                $amount = (int)round((float)$itemRow['total'] * 100);
                if ($amount < 0) {
                    return [
                        'ok' => false,
                        'error' => 'Negative payslip item amount found on payslip \'' . $payslipRow['id'] . '\'.'
                    ];
                }

                $item = [
                    'code' => trim($itemRow['payslip_item_type_code']),
                    'description' => $itemRow['description'],
                    'amount' => $amount
                ];

                $isIncome = $itemRow['payslip_category_code'] === 'INCO';
                $isAllowance = $itemRow['payslip_category_code'] === 'ALLO';
                $isNettPayFringeBenefit = $itemRow['payslip_category_code'] === 'FBEN' && $itemRow['include_in_nett_pay'] === true;

                if ($isIncome || $isAllowance || $isNettPayFringeBenefit) {
                    if ($isIncome && $itemRow['units'] !== null) {
                        $item['hours'] = round((float)$itemRow['units'], 2);
                    }
                    if ($isIncome && $itemRow['rate'] !== null) {
                        $item['rate'] = (int)round((float)$itemRow['rate'] * 100);
                    }

                    $earnings[] = $item;
                    $grossPay += $amount;
                } else if ($itemRow['payslip_category_code'] === 'DEDU') {
                    $deductions[] = $item;
                    $totalDeductions += $amount;
                } else if ($itemRow['payslip_category_code'] === 'CONT') {
                    $employerContributions[] = $item;
                }
            }

            $employeeCode = 'EMP' . $payslipRow['employee_code'];
            $idempotencyKey = 'payaccsys:' . $companyIdentifier . ':' . $payrunId . ':' . $employeeCode;
            $spendlUserId = trim((string)$payslipRow['spendl_user_id']);

            if (strlen($idempotencyKey) > 200) {
                return [
                    'ok' => false,
                    'error' => 'The idempotency key for payslip \'' . $payslipRow['id'] . '\' exceeds 200 characters.'
                ];
            }

            $payloads[] = [
                'payslipId' => (int)$payslipRow['id'],
                'employeeId' => (int)$payslipRow['employee_id'],
                'payload' => [
                    'idempotencyKey' => $idempotencyKey,
                    'source' => 'payaccsys',
                    'recipient' => [
                        'email' => $payslipRow['email_address'],
                        'idNumber' => $payslipRow['id_number'],
                        'employeeCode' => $employeeCode,
                        'spendlUserId' => $spendlUserId === '' ? null : $spendlUserId
                    ],
                    'consent' => [
                        'optedInAt' => $consentDate->format('Y-m-d\TH:i:s\Z')
                    ],
                    'employer' => [
                        'name' => $companyRow['name'],
                        'payeReference' => $companyRow['paye_reference_number']
                    ],
                    'payslip' => [
                        'payrunId' => (string)$payslipRow['payrun_id'],
                        'periodStart' => $payslipRow['from_date'],
                        'periodEnd' => $payslipRow['to_date'],
                        'payDate' => $payDate->format('Y-m-d'),
                        'currency' => 'ZAR',
                        'grossPay' => $grossPay,
                        'totalDeductions' => $totalDeductions,
                        'netPay' => $grossPay - $totalDeductions,
                        'earnings' => $earnings,
                        'deductions' => $deductions,
                        'employerContributions' => $employerContributions
                    ]
                ]
            ];
        }

        return [
            'ok' => true,
            'payloads' => $payloads
        ];
    }

    // Returns the temporary Spendl API configuration used during the build phase.
    private function getSpendlApiConfiguration(): array
    {
        $baseUrl = defined('CONF_SPENDL_API_URL') ? CONF_SPENDL_API_URL : 'https://ingest.staging.spendl.money';
        $apiKey = defined('CONF_SPENDL_API_KEY') ? trim((string)CONF_SPENDL_API_KEY) : '';
        $apiSecret = defined('CONF_SPENDL_API_SECRET') ? trim((string)CONF_SPENDL_API_SECRET) : '';
        $accessToken = defined('CONF_SPENDL_ACCESS_TOKEN') ? trim((string)CONF_SPENDL_ACCESS_TOKEN) : '';

        if ($apiKey === 'SPENDL_API_KEY_PLACEHOLDER') $apiKey = '';
        if ($apiSecret === 'SPENDL_API_SECRET_PLACEHOLDER') $apiSecret = '';
        if ($accessToken === 'SPENDL_ACCESS_TOKEN_PLACEHOLDER') $accessToken = '';

        # Prevent an accidental external request while the temporary credentials are still placeholders.
        if ($apiKey === '' || ($apiSecret === '' && $accessToken === '')) {
            return [
                'ok' => false,
                'error' => 'Spendl API credentials have not been configured.',
                'configurationRequired' => true
            ];
        }

        return [
            'ok' => true,
            'baseUrl' => rtrim($baseUrl, '/'),
            'apiKey' => $apiKey,
            'apiSecret' => $apiSecret,
            'accessToken' => $accessToken
        ];
    }

    // Uses a configured testing token when no API secret is available; otherwise requests a one-hour token.
    private function requestSpendlAccessToken(array $configuration): array
    {
        if ($configuration['apiSecret'] === '') {
            return [
                'ok' => true,
                'accessToken' => $configuration['accessToken'],
                'expiresIn' => null,
                'preIssued' => true
            ];
        }

        $requestResult = $this->sendSpendlJsonRequest(
            $configuration['baseUrl'] . '/auth/token',
            [
                'apiKey' => $configuration['apiKey'],
                'apiSecret' => $configuration['apiSecret']
            ]
        );

        if ($requestResult['transportOk'] !== true) {
            return [
                'ok' => false,
                'error' => 'Unable to connect to the Spendl authentication endpoint.',
                'details' => $requestResult['error']
            ];
        }

        if (
            $requestResult['httpStatus'] < 200 ||
            $requestResult['httpStatus'] >= 300
        ) {
            return [
                'ok' => false,
                'error' => $this->getSpendlErrorMessage(
                    $requestResult,
                    'Spendl authentication failed.'
                ),
                'httpStatus' => $requestResult['httpStatus'],
                'errorType' => $this->getSpendlErrorType($requestResult)
            ];
        }

        if (
            !is_array($requestResult['response']) ||
            !isset($requestResult['response']['accessToken']) ||
            trim($requestResult['response']['accessToken']) === ''
        ) {
            return [
                'ok' => false,
                'error' => 'Spendl authentication returned no access token.',
                'httpStatus' => $requestResult['httpStatus']
            ];
        }

        return [
            'ok' => true,
            'accessToken' => $requestResult['response']['accessToken'],
            'expiresIn' => isset($requestResult['response']['expiresIn'])
                ? $requestResult['response']['expiresIn']
                : null
        ];
    }

    // Sends one structured payslip payload to Spendl.
    private function sendSpendlPayslip(string $baseUrl, string $accessToken, array $payload): array
    {
        return $this->sendSpendlJsonRequest(
            rtrim($baseUrl, '/') . '/api/payslips',
            $payload,
            [
                'Authorization: Bearer ' . $accessToken,
                'X-Idempotency-Key: ' . $payload['idempotencyKey']
            ]
        );
    }

    // Sends a JSON POST request to Spendl
    private function sendSpendlJsonRequest(string $url, array $payload, array $additionalHeaders = []): array
    {
        $eventType = substr($url, -11) === '/auth/token' ? 'authentication' : 'payslip';

        $loggedHeaders = array_merge(['Accept: application/json', 'Content-Type: application/json'], $additionalHeaders);

        $this->logSpendlApiEvent($eventType . '.request', ['method' => 'POST', 'url' => $url, 'headers' => $loggedHeaders, 'body' => $payload]);

        $result = $this->sendJsonPostRequest($url, $payload, $additionalHeaders);

        $this->logSpendlApiEvent($eventType . '.response', $result);

        return $result;
    }

    // Converts a Spendl HTTP response into a stable result for the frontend payslip-response grid.
    private function formatSpendlDeliveryResult(array $payload, array $requestResult): array
    {
        $httpStatus = isset($requestResult['httpStatus']) ? (int)$requestResult['httpStatus'] : 0;
        $successful = isset($requestResult['transportOk']) && $requestResult['transportOk'] === true && ($httpStatus === 200 || $httpStatus === 201);
        $response = isset($requestResult['response']) && is_array($requestResult['response']) ? $requestResult['response'] : [];
        $result = [
            'ok' => $successful,
            'employeeCode' => $payload['recipient']['employeeCode'],
            'employeeEmail' => $payload['recipient']['email'],
            'idempotencyKey' => $payload['idempotencyKey'],
            'httpStatus' => $httpStatus,
            'status' => $successful ? (isset($response['status']) ? $response['status'] : 'submitted') : 'failed',
            'payslipId' => isset($response['payslipId']) ? $response['payslipId'] : null,
            'spendlUserId' => isset($response['spendlUserId']) ? $response['spendlUserId'] : null,
            'idempotentReplay' => isset($response['idempotentReplay']) ? (bool)$response['idempotentReplay'] : false
        ];

        if ($successful !== true) {
            $result['errorType'] = $this->getSpendlErrorType($requestResult);
            $result['error'] = $this->getSpendlErrorMessage($requestResult, 'Unable to send the payslip to Spendl.');
        }

        return $result;
    }

    // Saves the Spendl user matched to an employee and prevents an existing mapping from being overwritten.
    private function storeSpendlUserId(int $employeeId, $storedSpendlUserId, $returnedSpendlUserId, $db): array
    {
        if (!is_string($returnedSpendlUserId) && !is_numeric($returnedSpendlUserId)) {
            return ['ok' => false, 'error' => 'Spendl returned no valid user ID for the employee.'];
        }

        $returnedSpendlUserId = trim((string)$returnedSpendlUserId);
        $storedSpendlUserId = trim((string)$storedSpendlUserId);
        if ($returnedSpendlUserId === '') {
            return ['ok' => false, 'error' => 'Spendl returned no valid user ID for the employee.'];
        }

        if ($storedSpendlUserId !== '' && $storedSpendlUserId !== $returnedSpendlUserId) {
            return ['ok' => false, 'error' => 'Spendl returned a different user ID from the employee\'s saved mapping.'];
        }

        if ($storedSpendlUserId === $returnedSpendlUserId) {
            return ['ok' => true];
        }

        $sqlQuery =
            'UPDATE wallet_subscriptions SET spendl_user_id = $1 ' .
            'WHERE employee_id = $2 ' .
            'AND (spendl_user_id IS NULL OR BTRIM(spendl_user_id) = \'\' OR spendl_user_id = $1) ' .
            'RETURNING employee_id;';
        $sqlResult = $db->paramQuery($sqlQuery, [$returnedSpendlUserId, $employeeId]);
        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Unable to save the employee\'s Spendl user ID because the subscription is missing or its existing mapping differs.'
            ];
        }

        return ['ok' => true];
    }

    // Stores the structured payslip API response against the local PayAccSys records.
    private function storeWalletHistory(int $payrunId, int $payslipId, int $employeeId, array $payload, array $requestResult, array $deliveryResult, $db): array
    {
        $responseBody = null;
        if (isset($requestResult['response'])) {
            $responseBody = $requestResult['response'];
        } else if (isset($requestResult['rawResponse']) && trim((string)$requestResult['rawResponse']) !== '') {
            $responseBody = ['rawResponse' => $requestResult['rawResponse']];
        }

        $encodedResponse = $responseBody === null ? null : json_encode($responseBody);
        if ($responseBody !== null && $encodedResponse === false) {
            return ['ok' => false, 'error' => 'Unable to encode the Spendl response for wallet history.'];
        }

        $sqlQuery =
            'INSERT INTO wallet_histories (' .
            'payrun_id, payslip_id, employee_id, idempotency_key, http_status, transport_ok, ' .
            'response_status, spendl_payslip_id, spendl_user_id, idempotent_replay, ' .
            'error_type, error_message, response_body, created_on' .
            ') VALUES (' .
            '$1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, CURRENT_TIMESTAMP' .
            ') RETURNING id;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            $payrunId,
            $payslipId,
            $employeeId,
            $payload['idempotencyKey'],
            isset($requestResult['httpStatus']) ? (int)$requestResult['httpStatus'] : 0,
            isset($requestResult['transportOk']) && $requestResult['transportOk'] === true,
            isset($deliveryResult['status']) ? $deliveryResult['status'] : null,
            isset($deliveryResult['payslipId']) ? $deliveryResult['payslipId'] : null,
            isset($deliveryResult['spendlUserId']) ? $deliveryResult['spendlUserId'] : null,
            isset($deliveryResult['idempotentReplay']) && $deliveryResult['idempotentReplay'] === true,
            isset($deliveryResult['errorType']) ? $deliveryResult['errorType'] : null,
            isset($deliveryResult['error']) ? $deliveryResult['error'] : null,
            $encodedResponse
        ]);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Unable to store the Spendl response in wallet history.'];
        }

        $historyRow = $sqlResult->fetchAssociative();
        if ($historyRow === false || !isset($historyRow['id'])) {
            return ['ok' => false, 'error' => 'The wallet history insert returned no history ID.'];
        }

        return [
            'ok' => true,
            'walletHistoryId' => (int)$historyRow['id']
        ];
    }

    // Loads the template and company presentation data shared by wallet payslip PDFs.
    private function loadWalletPayslipPdfContext($db): array
    {
        System::includeFile('payslip_printing/PayslipPrinterDefault.php');

        $printer = new PayslipPrinter([]);
        $templateConfig = $printer->getConfigParameters();
        unset($printer);

        $sqlResult = $db->paramQuery(
            'SELECT value FROM config WHERE name = \'client_data_dir\';',
            []
        );
        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return ['ok' => false, 'error' => 'Unable to load the payslip image directory configuration.'];
        }

        $configRow = $sqlResult->fetchAssociative();
        $imageDir = CONF_CLIENT_DIR . $configRow['value'] . '/payslip_images/';

        $sqlQuery =
            'SELECT payslip_templates.id, payslip_template_config.name, payslip_template_config.value ' .
            'FROM payslip_templates ' .
            'LEFT JOIN payslip_template_config ON payslip_template_id = payslip_templates.id ' .
            'WHERE payslip_templates.name = \'default\';';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid()) {
            return ['ok' => false, 'error' => 'Unable to load the default payslip template configuration.'];
        }

        $config = [];
        while ($templateRow = $sqlResult->fetchAssociative()) {
            if ($templateRow['name'] === null || trim((string)$templateRow['name']) === '') {
                continue;
            }

            $isImage = false;
            foreach ($templateConfig as $parameter) {
                if ($templateRow['name'] === $parameter['name'] && $parameter['type'] === 'image') {
                    $isImage = true;
                    $imagePath = $imageDir . $templateRow['value'] . '.png';
                    if (file_exists($imagePath)) {
                        $config[$templateRow['name']] = $imagePath;
                    }
                    break;
                }
            }

            if (!$isImage) {
                $config[$templateRow['name']] = $templateRow['value'];
            }
        }

        $sqlQuery =
            'SELECT name, postal_address_line_1, postal_address_line_2, postal_address_line_3, ' .
            'postal_address_code, tel_number, fax_number, email_address ' .
            'FROM company_details ORDER BY id DESC LIMIT 1;';
        $sqlResult = $db->paramQuery($sqlQuery, []);
        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return ['ok' => false, 'error' => 'Unable to load company details for the payslip PDF.'];
        }

        return [
            'ok' => true,
            'config' => $config,
            'company' => $sqlResult->fetchAssociative()
        ];
    }

    // Generates one unencrypted individual payslip PDF for the Spendl document endpoint.
    private function generateWalletPayslipPdf(int $payslipId, array $pdfContext, $user, $db): array
    {
        $payslipQuery =
            'SELECT DISTINCT ' .
            'payslips.id, payslips.from_date, payslips.to_date, payslips.employee_id, ' .
            'employees.full_names, employees.last_name, employees.alias, employees.id_number, ' .
            'employees.passport_number, employees.income_tax_number, employees.cell_number, ' .
            'employees.email_address, departments.name AS department_name, employees.employment_position, ' .
            'employees.employment_start_date, employees.postal_address_line_1, ' .
            'employees.postal_address_line_2, employees.postal_address_line_3, ' .
            'employees.postal_address_code, employees.code, employee_bank_details.account_number, ' .
            'employee_bank_details.branch_code, bank_account_types.name AS bank_account_type, ' .
            'financial_institutions.name AS financial_institution_name ' .
            'FROM payslips ' .
            'LEFT JOIN employees ON employees.id = payslips.employee_id ' .
            'LEFT JOIN departments ON departments.id = employees.department_id ' .
            'LEFT JOIN employee_bank_details ON employee_bank_details.employee_id = employees.id ' .
            'LEFT JOIN bank_account_types ON employee_bank_details.bank_account_type_code = bank_account_types.code ' .
            'LEFT JOIN financial_institutions ON employee_bank_details.financial_institution_code = financial_institutions.code ' .
            'WHERE payslips.id = $1 AND payslips.status_code = \'ACTI\' ' .
            'ORDER BY employees.id ASC;';
        $payslipResult = $db->paramQuery($payslipQuery, [$payslipId]);
        if (!$payslipResult->isValid()) {
            return ['ok' => false, 'error' => 'Unable to load payslip details for the Spendl PDF.'];
        }
        if ($payslipResult->getRowCount() === 0) {
            return ['ok' => false, 'error' => 'The active payslip required for the Spendl PDF was not found.'];
        }

        $payslipRow = $payslipResult->fetchAssociative();
        $printer = new PayslipPrinter([]);
        $printer->clear();
        $printer->disableEncryption();
        $printer->setConfig($pdfContext['config']);

        $company = $pdfContext['company'];
        $printer->setCompanyName((string)$company['name']);
        $printer->setCompanyAddress(
            (string)$company['postal_address_line_1'],
            (string)$company['postal_address_line_2'],
            (string)$company['postal_address_line_3'],
            (string)$company['postal_address_code']
        );
        $printer->setCompanyTel((string)$company['tel_number']);
        $printer->setCompanyFaxNumber((string)$company['fax_number']);
        $printer->setCompanyEmail((string)$company['email_address']);
        $printer->setCompanyLogo('');

        $printer->setEmployeeFullName(trim((string)$payslipRow['full_names'] . ' ' . (string)$payslipRow['last_name']));
        $printer->setEmployeeAlias((string)$payslipRow['alias']);
        $printer->setEmployeeCode((string)$payslipRow['code']);
        $printer->setEmployeeDepartment((string)$payslipRow['department_name']);
        $printer->setEmployeePosition((string)$payslipRow['employment_position']);
        $printer->setEmployeeEmploymentStart((string)$payslipRow['employment_start_date']);
        $printer->setEmployeeEmail((string)$payslipRow['email_address']);
        $printer->setEmployeeAddress(
            (string)$payslipRow['postal_address_line_1'],
            (string)$payslipRow['postal_address_line_2'],
            (string)$payslipRow['postal_address_line_3'],
            (string)$payslipRow['postal_address_code']
        );
        $printer->setEmployeeCell((string)$payslipRow['cell_number']);
        $printer->setEmployeeIdNumber((string)$payslipRow['id_number']);
        $printer->setEmployeePassportNumber((string)$payslipRow['passport_number']);
        $printer->setEmployeeIncomeTaxNumber((string)$payslipRow['income_tax_number']);
        $printer->setEmployeeBankType((string)$payslipRow['bank_account_type']);
        $printer->setEmployeeBankName((string)$payslipRow['financial_institution_name']);
        $printer->setEmployeeAccountNumber((string)$payslipRow['account_number']);
        $printer->setEmployeeBankCode((string)$payslipRow['branch_code']);
        $printer->setEmployeePeriod($payslipRow['from_date'] . ' - ' . $payslipRow['to_date']);
        $printer->setPayslipToDate((string)$payslipRow['to_date']);

        $itemQuery =
            'SELECT DISTINCT payslip_items.id, payslip_items.payslip_item_type_code, ' .
            'payslip_item_types.payslip_item_unit_code, payslip_item_types.payslip_category_code, ' .
            'payslip_categories.name AS payslip_category_name, payslip_items.description, ' .
            'payslip_items.units, payslip_items.rate, payslip_items.total, ' .
            'payslip_items.include_in_nett_pay ' .
            'FROM payslip_items ' .
            'LEFT JOIN payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .
            'LEFT JOIN payslip_categories ON payslip_categories.code = payslip_item_types.payslip_category_code ' .
            'WHERE payslip_items.payslip_id = $1 ' .
            'ORDER BY payslip_categories.name DESC;';
        $itemResult = $db->paramQuery($itemQuery, [$payslipId]);
        if (!$itemResult->isValid()) {
            unset($printer);
            return ['ok' => false, 'error' => 'Unable to load payslip items for the Spendl PDF.'];
        }

        $hoursWorked = null;
        $daysWorked = null;
        while ($itemRow = $itemResult->fetchAssociative()) {
            if ($itemRow['payslip_item_unit_code'] === 'PHOU') {
                $hoursWorked = $itemRow['units'];
            } else if ($itemRow['payslip_item_unit_code'] === 'PDAY') {
                $daysWorked = $itemRow['units'];
            }

            $amount = $itemRow['total'];
            if ($itemRow['units'] !== null && $itemRow['rate'] !== null) {
                $amount = doubleval($itemRow['units']) * doubleval($itemRow['rate']);
            }

            $description = (string)$itemRow['description'];
            if ($itemRow['payslip_item_type_code'] == '1005' || $itemRow['payslip_item_type_code'] == '5008' || $itemRow['payslip_item_type_code'] == '5009') {
                $description .= ' (' . $hoursWorked . ' hours @ ' . $itemRow['rate'] . ' per hour)';
            }
            if ($itemRow['payslip_item_type_code'] == '1001') {
                $description .= ' (' . $hoursWorked . ' hours @ ' . $itemRow['rate'] . ' per hour)';
            }
            if ($itemRow['payslip_item_type_code'] == '1002') {
                $description .= ' (' . $daysWorked . ' days @ ' . $itemRow['rate'] . ' per day)';
            }

            $printer->addPayslipItem(
                (string)$itemRow['payslip_category_name'],
                $description,
                (string)$amount,
                (string)$itemRow['include_in_nett_pay']
            );
        }

        $leaveData = \LeaveUtil\calculateLeaveBalances(
            $payslipRow['employee_id'],
            $payslipRow['from_date'],
            $payslipRow['to_date'],
            $user,
            $db
        );
        foreach ($leaveData as $name => $leaveItem) {
            $printer->addLeaveItem(
                (string)$name,
                (string)$leaveItem['adjustment'],
                (string)$leaveItem['accrued'],
                (string)$leaveItem['taken'],
                (string)$leaveItem['balance'],
                (string)$leaveItem['unit']
            );
        }

        try {
            $randomName = bin2hex(random_bytes(16));
        } catch (Exception $exception) {
            unset($printer);
            return ['ok' => false, 'error' => 'Unable to create a secure temporary PDF filename.'];
        }

        $directory = rtrim(CONF_TEMP_DIR, '/\\') . DIRECTORY_SEPARATOR . 'spendl_' . $randomName . DIRECTORY_SEPARATOR;
        if (!@mkdir($directory, 0777, true) && !is_dir($directory)) {
            unset($printer);
            return ['ok' => false, 'error' => 'Unable to create the temporary Spendl PDF directory.'];
        }

        $pdfPath = $directory . 'payslip_' . $payslipId . '.pdf';
        if (!$printer->printPayslip() || !$printer->saveToFile($pdfPath) || !is_file($pdfPath)) {
            unset($printer);
            $this->cleanupWalletPayslipPdf(['path' => $pdfPath, 'directory' => $directory]);
            return ['ok' => false, 'error' => 'Unable to generate the Spendl payslip PDF.'];
        }
        unset($printer);

        $fileSize = filesize($pdfPath);
        if ($fileSize === false || $fileSize <= 0) {
            $this->cleanupWalletPayslipPdf(['path' => $pdfPath, 'directory' => $directory]);
            return ['ok' => false, 'error' => 'The generated Spendl payslip PDF is empty.'];
        }
        if ($fileSize > (5 * 1024 * 1024)) {
            $this->cleanupWalletPayslipPdf(['path' => $pdfPath, 'directory' => $directory]);
            return ['ok' => false, 'error' => 'The generated Spendl payslip PDF exceeds the 5 MB limit.'];
        }

        $fileHandle = @fopen($pdfPath, 'rb');
        $signature = $fileHandle === false ? false : fread($fileHandle, 5);
        if ($fileHandle !== false) {
            fclose($fileHandle);
        }
        if ($signature !== '%PDF-') {
            $this->cleanupWalletPayslipPdf(['path' => $pdfPath, 'directory' => $directory]);
            return ['ok' => false, 'error' => 'The generated Spendl document is not a valid PDF file.'];
        }

        return [
            'ok' => true,
            'path' => $pdfPath,
            'directory' => $directory,
            'fileName' => basename($pdfPath),
            'fileSize' => $fileSize
        ];
    }

    // Uploads one generated PDF to the Spendl payslip document endpoint.
    private function sendSpendlPayslipDocument(string $baseUrl, string $accessToken, string $spendlPayslipId, string $pdfPath): array
    {
        if (!function_exists('curl_init') || !class_exists('CURLFile')) {
            $result = [
                'transportOk' => false,
                'httpStatus' => 0,
                'response' => null,
                'error' => 'The PHP cURL file-upload support is not available.'
            ];
            $this->logSpendlApiEvent('document.response', $result);
            return $result;
        }
        if (!is_file($pdfPath)) {
            $result = [
                'transportOk' => false,
                'httpStatus' => 0,
                'response' => null,
                'error' => 'The generated payslip PDF could not be found for upload.'
            ];
            $this->logSpendlApiEvent('document.response', $result);
            return $result;
        }

        $url = rtrim($baseUrl, '/') . '/api/payslips/' . rawurlencode($spendlPayslipId) . '/document';
        $headers = [
            'Accept: application/json',
            'Authorization: Bearer ' . $accessToken
        ];
        $this->logSpendlApiEvent('document.request', [
            'method' => 'POST',
            'url' => $url,
            'headers' => $headers,
            'body' => [
                'file' => [
                    'name' => basename($pdfPath),
                    'mimeType' => 'application/pdf',
                    'size' => filesize($pdfPath)
                ]
            ]
        ]);

        $curlHandle = curl_init();
        curl_setopt($curlHandle, CURLOPT_URL, $url);
        curl_setopt($curlHandle, CURLOPT_POST, true);
        curl_setopt($curlHandle, CURLOPT_POSTFIELDS, [
            'file' => new CURLFile($pdfPath, 'application/pdf', basename($pdfPath))
        ]);
        curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curlHandle, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($curlHandle, CURLOPT_TIMEOUT, 60);
        curl_setopt($curlHandle, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curlHandle, CURLOPT_HTTPHEADER, $headers);

        $responseBody = curl_exec($curlHandle);
        $httpStatus = (int)curl_getinfo($curlHandle, CURLINFO_HTTP_CODE);
        if ($responseBody === false) {
            $error = curl_error($curlHandle);
            @curl_close($curlHandle);
            $result = [
                'transportOk' => false,
                'httpStatus' => $httpStatus,
                'response' => null,
                'error' => $error
            ];
            $this->logSpendlApiEvent('document.response', $result);
            return $result;
        }
        @curl_close($curlHandle);

        $decodedResponse = json_decode($responseBody, true);
        if ($decodedResponse === null && trim($responseBody) !== '' && strtolower(trim($responseBody)) !== 'null') {
            $result = [
                'transportOk' => true,
                'httpStatus' => $httpStatus,
                'response' => null,
                'rawResponse' => $responseBody,
                'error' => null
            ];
            $this->logSpendlApiEvent('document.response', $result);
            return $result;
        }

        $result = [
            'transportOk' => true,
            'httpStatus' => $httpStatus,
            'response' => $decodedResponse,
            'rawResponse' => null,
            'error' => null
        ];
        $this->logSpendlApiEvent('document.response', $result);
        return $result;
    }

    // Converts the PDF document response into a stable result for the frontend and history table.
    private function formatSpendlDocumentResult(array $requestResult, ?string $fallbackErrorType = null): array
    {
        $httpStatus = isset($requestResult['httpStatus']) ? (int)$requestResult['httpStatus'] : 0;
        $successful = isset($requestResult['transportOk']) && $requestResult['transportOk'] === true && $httpStatus >= 200 && $httpStatus < 300;
        $response = isset($requestResult['response']) && is_array($requestResult['response']) ? $requestResult['response'] : [];
        $result = [
            'ok' => $successful,
            'httpStatus' => $httpStatus,
            'status' => $successful ? (isset($response['status']) ? $response['status'] : 'delivered') : 'failed',
            'deliveredAt' => isset($response['deliveredAt']) ? $response['deliveredAt'] : null
        ];

        if ($successful !== true) {
            $result['errorType'] = $this->getSpendlErrorType($requestResult);
            if ($result['errorType'] === null) {
                $result['errorType'] = $fallbackErrorType;
            }
            $result['error'] = $this->getSpendlErrorMessage(
                $requestResult,
                'Unable to upload the payslip PDF to Spendl.'
            );
        }

        return $result;
    }

    // Stores the document API result on the same wallet history row as the structured response.
    private function storeWalletDocumentResult(int $walletHistoryId, array $requestResult, array $documentResult, $db): array
    {
        $responseBody = null;
        if (isset($requestResult['response'])) {
            $responseBody = $requestResult['response'];
        } else if (isset($requestResult['rawResponse']) && trim((string)$requestResult['rawResponse']) !== '') {
            $responseBody = ['rawResponse' => $requestResult['rawResponse']];
        }

        $encodedResponse = $responseBody === null ? null : json_encode($responseBody);
        if ($responseBody !== null && $encodedResponse === false) {
            return ['ok' => false, 'error' => 'Unable to encode the Spendl document response for wallet history.'];
        }

        $sqlQuery =
            'UPDATE wallet_histories SET ' .
            'document_http_status = $1, document_transport_ok = $2, document_status = $3, ' .
            'document_error_type = $4, document_error_message = $5, document_response_body = $6, ' .
            'document_uploaded_on = CASE WHEN $7::boolean IS TRUE THEN CURRENT_TIMESTAMP ELSE NULL END ' .
            'WHERE id = $8 RETURNING id;';
        $sqlResult = $db->paramQuery($sqlQuery, [
            isset($requestResult['httpStatus']) ? (int)$requestResult['httpStatus'] : 0,
            isset($requestResult['transportOk']) && $requestResult['transportOk'] === true,
            isset($documentResult['status']) ? $documentResult['status'] : null,
            isset($documentResult['errorType']) ? $documentResult['errorType'] : null,
            isset($documentResult['error']) ? $documentResult['error'] : null,
            $encodedResponse,
            isset($documentResult['ok']) && $documentResult['ok'] === true,
            $walletHistoryId
        ]);
        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return ['ok' => false, 'error' => 'Unable to store the Spendl document response in wallet history.'];
        }

        return ['ok' => true];
    }

    // Removes the generated PDF and its dedicated temporary directory.
    private function cleanupWalletPayslipPdf(array $pdfResult): void
    {
        if (isset($pdfResult['path']) && is_file($pdfResult['path'])) {
            @unlink($pdfResult['path']);
        }
        if (isset($pdfResult['directory']) && is_dir($pdfResult['directory'])) {
            @rmdir($pdfResult['directory']);
        }
    }

    // Reads the stable Spendl error type from its standard error envelope.
    private function getSpendlErrorType(array $requestResult)
    {
        if (
            isset($requestResult['response']['error']) &&
            is_array($requestResult['response']['error']) &&
            isset($requestResult['response']['error']['type'])
        ) {
            return $requestResult['response']['error']['type'];
        }

        return null;
    }

    // Returns a readable error without exposing credentials or request payload data.
    private function getSpendlErrorMessage(array $requestResult, string $defaultMessage): string
    {
        if (
            isset($requestResult['response']['error']) &&
            is_array($requestResult['response']['error']) &&
            isset($requestResult['response']['error']['message']) &&
            trim($requestResult['response']['error']['message']) !== ''
        ) {
            return $requestResult['response']['error']['message'];
        }

        if (isset($requestResult['error']) && trim((string)$requestResult['error']) !== '') {
            return $requestResult['error'];
        }

        if (isset($requestResult['rawResponse']) && trim((string)$requestResult['rawResponse']) !== '') {
            return $requestResult['rawResponse'];
        }

        return $defaultMessage;
    }

    // Writes test diagnostics without exposing Spendl credentials or bearer tokens.
    private function logSpendlApiEvent(string $event, array $context): void
    {
        $logContext = $this->redactSpendlLogData($context);
        $encodedContext = json_encode($logContext, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encodedContext === false) {
            $encodedContext = '{"logEncodingError":true}';
        }

        error_log('[Spendl API][' . $event . '] ' . $encodedContext);
    }

    private function redactSpendlLogData($value)
    {
        if (is_array($value)) {
            $redacted = [];
            foreach ($value as $key => $item) {
                $normalizedKey = is_string($key) ? strtolower($key) : '';
                if (in_array($normalizedKey, ['apikey', 'apisecret', 'accesstoken', 'authorization'], true)) {
                    $redacted[$key] = '[REDACTED]';
                } else {
                    $redacted[$key] = $this->redactSpendlLogData($item);
                }
            }
            return $redacted;
        }

        if (is_string($value)) {
            $value = preg_replace('/(Authorization:\s*Bearer\s+)[^\s,]+/i', '$1[REDACTED]', $value);
            return preg_replace('/("(?:apiKey|apiSecret|accessToken)"\s*:\s*")[^"]*(")/i', '$1[REDACTED]$2', $value);
        }

        return $value;
    }

    // Function to build payment batch data required for frontend preview and Payaccsys Payments API
    private function buildPaymentsBatch($payrunId, $user, $db)
    {
        // Confirm that the payrun exists and has been processed.
        $sqlQuery =
            'SELECT ' .
            'payruns.id, ' .
            'payruns.description, ' .
            'payruns.to_date, ' .
            'payruns.processed_on ' .
            'FROM ' .
            'payruns ' .
            'WHERE ' .
            'payruns.id = $1;';

        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);

        if (!$sqlResult->isValid()) {
           return [
                'ok' => false,
                'error' => 'Database error.'
            ];
        }

        if ($sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Payrun \'' . $payrunId . '\' not found.'
            ];
        }

        $payrunRow = $sqlResult->fetchAssociative();

        if ($payrunRow['processed_on'] === null) {
            return [
                'ok' => false,
                'error' => 'The specified payrun has not been processed.'
            ];
        }

        // Temporary payment reference until company-level configuration exists.
        $companyAlias = isset($user['companyAlias']) ? trim($user['companyAlias']) : 'Company';

        $paymentReference = trim(preg_replace('/[^A-Za-z0-9 ]/', '', $companyAlias));

        // Load the active payment transactions
        $loadResult = $this->loadPaymentsBatchPreview($payrunId, $user, $db);

        if ($loadResult['ok'] !== true) {
            return $loadResult;
        }

        $transactions = [];
        $totalAmountCents = 0;
        $batchIsReady = true;

        foreach ($loadResult['transactions'] as $transaction) {
            $transaction = $this->validatePaymentTransaction($transaction);

            if ($transaction['localCheck']['valid'] !== true) {
                $batchIsReady = false;
            }

            $totalAmountCents += $transaction['amountCents'];
            $transactions[] = $transaction;
        }

        $records = count($transactions);

        if ($records === 0) {
            $batchIsReady = false;
        }

        /*
        * Only calculate a usable hash when every transaction has passed the local checks. An invalid preview must not be sent to the API.
        */
        $hashValue = null;

        // if ($batchIsReady) {
        //     $hashValue = $this->calculatePaymentsHashValue($transactions);
        // }

        $response = [
            'ok' => true,
            'batch' => [
                'payrunId' => $payrunId,

                // Initial defaults
                'description' => $payrunRow['description'],
                'paymentReference' => $paymentReference,
                'actionDate' => $payrunRow['to_date'],

                'records' => $records,
                'totalAmount' => number_format($totalAmountCents / 100, 2, '.', ''),
                'ready' => $batchIsReady,
                'transactions' => $transactions
            ]
        ];

        return $response;
    }

    //Helper function related to Payaccsys Payments Send/Validate functionality - returns normalised transactions
    //Loads the processed payrun and its active payment transactions
    private function loadPaymentsBatchPreview($payrunId, $user, $db){

     /*
        * Load active payslips and calculate net pay using the same formula currently used by the payment-export functionality:
        *
        * income - deductions + allowances + included fringe benefits
        */
        $sqlQuery =
            'WITH payment_details AS ( ' .

                'SELECT ' .
                'payslips.id AS payslip_id, ' .
                'payslips.employee_id, ' .

                'COALESCE(SUM(CASE ' .
                    'WHEN payslip_item_types.payslip_category_code = \'INCO\' ' .
                    'THEN payslip_items.total ' .
                    'ELSE 0 ' .
                'END), 0) AS total_income, ' .

                'COALESCE(SUM(CASE ' .
                    'WHEN payslip_item_types.payslip_category_code = \'DEDU\' ' .
                    'THEN payslip_items.total ' .
                    'ELSE 0 ' .
                'END), 0) AS total_deductions, ' .

                'COALESCE(SUM(CASE ' .
                    'WHEN payslip_item_types.payslip_category_code = \'ALLO\' ' .
                    'THEN payslip_items.total ' .
                    'ELSE 0 ' .
                'END), 0) AS total_allowances, ' .

                'COALESCE(SUM(CASE ' .
                    'WHEN payslip_item_types.payslip_category_code = \'FBEN\' ' .
                    'AND payslip_items.include_in_nett_pay = TRUE ' .
                    'THEN payslip_items.total ' .
                    'ELSE 0 ' .
                'END), 0) AS included_fringe_benefits ' .

                'FROM ' .
                'payslips ' .

                'LEFT JOIN ' .
                'payslip_items ON payslip_items.payslip_id = payslips.id ' .

                'LEFT JOIN ' .
                'payslip_item_types ON payslip_item_types.code = payslip_items.payslip_item_type_code ' .

                'WHERE ' .
                'payslips.payrun_id = $1 AND ' .
                'payslips.status_code = \'ACTI\' ' .

                'GROUP BY ' .
                'payslips.id, ' .
                'payslips.employee_id ' .

            ') ' .

            'SELECT ' .
            'payslips.id AS payslip_id, ' .
            'payslips.employee_id, ' .
            'employees.code AS employee_code, ' .
            'employees.full_names, ' .
            'employees.last_name, ' .
            'employees.alias, ' .
            'employees.email_address, ' .

            'employee_bank_details.id AS employee_bank_details_id, ' .
            'employee_bank_details.account_number, ' .
            'employee_bank_details.branch_code, ' .
            'employee_bank_details.bank_account_type_code, ' .

            'financial_institutions.name AS financial_institution_name, ' .
            'bank_account_types.name AS bank_account_type_name, ' .

            'CAST( ' .
                'payment_details.total_income - ' .
                'payment_details.total_deductions + ' .
                'payment_details.total_allowances + ' .
                'payment_details.included_fringe_benefits ' .
            'AS NUMERIC(15, 2)) AS nett_income ' .

            'FROM ' .
            'payslips ' .

            'INNER JOIN ' .
            'payment_details ON payment_details.payslip_id = payslips.id ' .

            'INNER JOIN ' .
            'employees ON employees.id = payslips.employee_id ' .

            'LEFT JOIN ' .
            'employee_bank_details ON employee_bank_details.employee_id = employees.id ' .

            'LEFT JOIN ' .
            'financial_institutions ON financial_institutions.code = employee_bank_details.financial_institution_code ' .

            'LEFT JOIN ' .
            'bank_account_types ON bank_account_types.code = employee_bank_details.bank_account_type_code ' .

            'WHERE ' .
            'payslips.payrun_id = $1 AND ' .
            'payslips.status_code = \'ACTI\' ' .

            'ORDER BY ' .
            'employees.alias ASC, ' .
            'payslips.id ASC;';

        $sqlResult = $db->paramQuery($sqlQuery, [$payrunId]);

        if (!$sqlResult->isValid()) {
            return [
                'ok' => false,
                'error' => 'Database error.'
            ];
        }

        $transactions = [];

        while ($sqlRow = $sqlResult->fetchAssociative()) {
            $accountNumber = preg_replace('/[^0-9]/', '', (string)$sqlRow['account_number']);

            $branchCode = preg_replace('/[^0-9]/', '', (string)$sqlRow['branch_code']);

            $accountType = null;

            if ($sqlRow['bank_account_type_code'] === 'CACC') {
                $accountType = 1;
            } else if ($sqlRow['bank_account_type_code'] === 'SACC') {
                $accountType = 2;
            }

            $accountHolderName = trim((string)$sqlRow['full_names'] . ' ' . (string)$sqlRow['last_name']);

            if ($accountHolderName === '') {
                $accountHolderName = trim((string)$sqlRow['alias']);
            }

            $emailAddress = trim((string)$sqlRow['email_address']);
            if( $emailAddress === ''){
                $emailAddress = null;
            }

            $amountCents = (int)round(((float)$sqlRow['nett_income']) * 100);
            $employeeCode = trim((string)$sqlRow['employee_code']);
            $uniqueReference = $employeeCode;

            $transactions[] = [
                'payslipId' => (int)$sqlRow['payslip_id'],
                'employeeId' => (int)$sqlRow['employee_id'],
                'employeeCode' => $employeeCode,
                'uniqueReference' => $uniqueReference,
                'employeeAlias' => $sqlRow['alias'],
                'employeeFullNames' => $sqlRow['full_names'],
                'employeeSurname' => $sqlRow['last_name'],

                'hasBankDetails' => ($sqlRow['employee_bank_details_id'] !== null),

                'accountHolderName' => $accountHolderName,
                'bankName' => $sqlRow['financial_institution_name'],
                'accountNumber' => $accountNumber,
                'branchCode' => $branchCode,
                'accountType' => $accountType,
                'accountTypeName' => $sqlRow['bank_account_type_name'],
                'emailAddress' => $emailAddress,

                // Retained internally for exact total and hash calculations.
                'amountCents' => $amountCents,

                'amount' => number_format($amountCents / 100, 2, '.', ''),
                'supplierType' => ''
            ];
        }

        return [
            'ok' => true,
            'transactions' => $transactions
        ];
    }

    //Helper function related to Payaccsys Payments Send/Validate functionality - local checks per transaction
    // Applies the local required-field checks to one transaction.
    private function validatePaymentTransaction($transaction)
    {
        $localErrors = [];

        if ($transaction['hasBankDetails'] !== true) {
            $localErrors[] = 'No bank details have been captured.';
        }

        if ($transaction['accountNumber'] === '') {
            $localErrors[] = 'No bank account number has been captured.';
        } else if (strlen($transaction['accountNumber']) >20){
            $localErrors[] = 'The bank account number may not exceed 20 digits.';
        }

        if ($transaction['branchCode'] === '') {
            $localErrors[] = 'No branch code has been captured.';
        } else if (strlen($transaction['branchCode']) !== 6) {
            $localErrors[] = 'The branch code must contain six digits.';
        }

        if ($transaction['accountType'] === null) {
            $localErrors[] = 'The bank account type is not supported.';
        }

        if ($transaction['accountHolderName'] === '') {
            $localErrors[] = 'No bank account holder name is available.';
        }

        if ($transaction['amountCents'] <= 0) {
            $localErrors[] = 'The net pay amount must be greater than zero.';
        }

        $transaction['localCheck'] = [
            'valid' => count($localErrors) === 0,
            'message' => count($localErrors) === 0 ? 'Ready' : implode(' ', $localErrors), 'errors' => $localErrors
        ];

        return $transaction;
    }

    // //Helper function related to Payaccsys Payments Online Send/Validate functionality
    // //Calculates the 12-digit hash value for the batch of transactions
    // private function calculatePaymentsHashValue($transactions)
    // {
    //     $hashModulus = 1000000000000;

    //     /*
    //     * Returns the value of a potentially long decimal string modulo 1,000,000,000,000 without converting the entire value to an integer.
    //     */
    //     $decimalStringModulo = function ($value) use ($hashModulus) {
    //         $result = 0;
    //         $digits = preg_replace('/[^0-9]/', '', (string)$value);

    //         for ($i = 0; $i < strlen($digits); $i++) {
    //             $result = (($result * 10) + (int)$digits[$i]) % $hashModulus;
    //         }

    //         return $result;
    //     };

    //     /*
    //     * Multiplies two values modulo 1,000,000,000,000 without allowing the intermediate multiplication to overflow.
    //     */
    //     $multiplyModulo = function ($left, $right) use ($hashModulus) {
    //         $result = 0;
    //         $left = $left % $hashModulus;
    //         $right = (int)$right;

    //         while ($right > 0) {
    //             if (($right % 2) === 1) {
    //                 $result = ($result + $left) % $hashModulus;
    //             }

    //             $left = ($left * 2) % $hashModulus;

    //             $right = intdiv($right, 2);
    //         }

    //         return $result;
    //     };

    //     $hashCalculation = 0;
    //     $totalAmountCents = 0;

    //     foreach ($transactions as $transaction) {

    //         $accountNumberModulo = $decimalStringModulo($transaction['bankAccountNumber']);

    //         $transactionHash = $multiplyModulo($accountNumberModulo, $transaction['amountCents']);

    //         $hashCalculation = ($hashCalculation + $transactionHash) % $hashModulus;

    //         $totalAmountCents += $transaction['amountCents'];
    //     }

    //     // Add the total batch amount in cents.
    //     $hashCalculation = ($hashCalculation + ($totalAmountCents % $hashModulus)) % $hashModulus;

    //     return str_pad((string)$hashCalculation, 12, '0', STR_PAD_LEFT);
    // }

    // Loads and validates the server-side Payments Integrated API configuration
    private function getPaymentsIntegratedApiConfiguration(): array
    {
        $paymentsIntegratedUrl = defined('CONF_PAYMENTSINTEGRATED_API_URL') ? trim((string)CONF_PAYMENTSINTEGRATED_API_URL) : '';
        $paymentsIntegratedApiKey = defined('CONF_PAYMENTSINTEGRATED_API_KEY') ? trim((string)CONF_PAYMENTSINTEGRATED_API_KEY) : '';
        $paymentsIntegratedApiSecret = defined('CONF_PAYMENTSINTEGRATED_API_SECRET') ? trim((string)CONF_PAYMENTSINTEGRATED_API_SECRET) : '';
        $paymentsIntegratedAccessToken = defined('CONF_PAYMENTSINTEGRATED_API_ACCESS_TOKEN') ? trim((string)CONF_PAYMENTSINTEGRATED_API_ACCESS_TOKEN) : '';

        # Prevent an external request if credentials are incomplete
        if ($paymentsIntegratedUrl === '' || $paymentsIntegratedApiKey === '' || $paymentsIntegratedApiSecret === '' || $paymentsIntegratedAccessToken === '') {
            return [
                'ok' => false,
                'error' => 'Payments Integrated API configuration is incomplete.',
                'configurationRequired' => true
            ];
        }

        return [
            'ok' => true,
            'paymentsIntegratedUrl' => $paymentsIntegratedUrl,
            'paymentsIntegratedApiKey' => $paymentsIntegratedApiKey,
            'paymentsIntegratedApiSecret' => $paymentsIntegratedApiSecret,
            'paymentsIntegratedAccessToken' => $paymentsIntegratedAccessToken
        ];
    }

    // Loads an employee's existing Payments Integrated supplier mapping.
    private function loadPaymentsIntegratedSupplier(int $employeeId, $db): array
    {
        $sqlQuery =
            'SELECT id, employee_id, unique_reference, supplier_code, supplier_type ' .
            'FROM payments_integrated_suppliers ' .
            'WHERE employee_id = $1;';

        $sqlResult = $db->paramQuery($sqlQuery, [$employeeId]);

        if (!$sqlResult->isValid()) {
            return [
                'ok' => false,
                'error' => 'Unable to load the Payments Integrated supplier information.'
            ];
        }

        if ($sqlResult->getRowCount() === 0) {
            return [
                'ok' => true,
                'found' => false,
                'supplier' => null
            ];
        }

        if ($sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Multiple Payments Integrated supplier mappings were found for one employee.'
            ];
        }

        return [
            'ok' => true,
            'found' => true,
            'supplier' => $sqlResult->fetchAssociative()
        ];
    }

    // Loads the payrun data and returns the structured payments integrated payloads.
    private function buildPaymentsIntegratedPayloads(int $payrunId, array $batchSettings, array $user, $db): array
    {
        $batchResult = $this->buildPaymentsBatch($payrunId, $user, $db);

        if ($batchResult['ok'] !== true) {
            return $batchResult;
        }

        if (!isset($batchResult['batch']['ready']) || $batchResult['batch']['ready'] !== true) {
            return [
                'ok' => false,
                'error' => 'The payment batch contains transactions that are not ready to be sent.'
            ];
        }

        $payments = [];
        $paymentContexts = [];
        $seenPayslipIds = [];
        $immediatePayment = false;
        $oneDayPayment = false;

        //Payment option validation (two options can't be selected at the same time)
        switch ($batchSettings['paymentOption']) {
            case 'RTC':
                $immediatePayment = true;
                break;

            case 'SAMEDAY':
                $oneDayPayment = true;
                break;

            case 'STANDARD':
                break;

            default:
                return [
                    'ok' => false,
                    'error' => 'The selected payment option is invalid.'
                ];
        }

        foreach ($batchResult['batch']['transactions'] as $transaction) {
            if (!isset($transaction['payslipId']) || !is_numeric($transaction['payslipId']) || (int)$transaction['payslipId'] <= 0) {
                return [
                    'ok' => false,
                    'error' => 'A valid payslip ID is required for every payment.'
                ];
            }
            $payslipId = (int)$transaction['payslipId'];

            if (isset($seenPayslipIds[$payslipId])) {
                return [
                    'ok' => false,
                    'error' => 'Duplicate payment found for payslip \'' . $payslipId . '\'.'
                ];
            }

            $seenPayslipIds[$payslipId] = true;

            $paymentCustom = 'PAYSLIP-' . $payslipId;
            $employeeCode = trim((string)$transaction['employeeCode']);
            $employeeFullNames = trim((string)$transaction['employeeFullNames']);
            $employeeSurname = trim((string)$transaction['employeeSurname']);
            $employeeEmail = isset($transaction['emailAddress']) ? trim((string)$transaction['emailAddress']) : '';
            $uniqueReference = trim((string)$transaction['uniqueReference']);

            $employeeId = (int)$transaction['employeeId'];
            $supplierResult = $this->loadPaymentsIntegratedSupplier($employeeId, $db);

            if ($supplierResult['ok'] !== true) {
                return $supplierResult;
            }

            $supplierCode = null;
            $supplierType = null;

            if ($supplierResult['found'] === true) {
                $storedSupplier = $supplierResult['supplier'];

                $storedUniqueReference = trim((string)$storedSupplier['unique_reference']);

                //Each employee must have one unique referene. The stored reference must match the one to be sent to avoid creating duplicate suppliers for the same employee on provider's side.
                if (!hash_equals($storedUniqueReference, $uniqueReference)) {
                    return [
                        'ok' => false,
                        'error' =>
                            'The stored Payments Integrated supplier reference does not ' .
                            'match employee code \'' . $employeeCode . '\'.'
                    ];
                }

                $supplierCode = trim((string)$storedSupplier['supplier_code']);
                $supplierType = trim((string)$storedSupplier['supplier_type']);

                if ($supplierType === '') {
                    return [
                        'ok' => false,
                        'error' =>
                            'The stored Payments Integrated supplier type for employee ' .
                            'code \'' . $employeeCode . '\' is incomplete.'
                    ];
                }
            }

            $payment = [
                'uniqueReference' => $uniqueReference,
                'supplierType' => $supplierType,
                'name' => $employeeFullNames,
                'lastName' => $employeeSurname,
                'bank' => (string)$transaction['bankName'],
                'accountType' => (int)$transaction['accountType'],
                'accountNumber' => (string)$transaction['accountNumber'],
                'branchCode' => (string)$transaction['branchCode'],
                'amount' => (float)$transaction['amount'],
                'paymentDate' => $batchSettings['paymentDate'],
                'payeeReference' => $batchSettings['paymentReference'],
                'immediatePayment' => $immediatePayment,
                'oneDayPayment' => $oneDayPayment,
                'custom' => $paymentCustom
            ];
            
            if($employeeEmail !== '') {
                $payment['emailAddress'] = $employeeEmail;
            }

            $payments[] = $payment;

            $paymentContexts[$paymentCustom] = [
                'payslipId' => $payslipId,
                'employeeId' => $employeeId,
                'employeeCode' => $employeeCode,
                'employeeName' => $employeeFullNames,
                'employeeSurname' => $employeeSurname,
                'uniqueReference' => $uniqueReference,
                'supplierCode' => $supplierCode,
                'supplierType' => $supplierType,
                'amount' => trim((string)$transaction['amount']),
            ];
        }

        return [
            'ok' => true,
            'payrunId' => $payrunId,
            'batchDescription' => $batchSettings['batchDescription'],
            'payments' => $payments,
            'paymentContexts' => $paymentContexts
        ];
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    // Helper function to create a JWT for the Payments Integrated API using the provided configuration.
    private function createPaymentsIntegratedJwt(array $configuration): array {

        if (!isset($configuration['paymentsIntegratedApiKey']) || trim((string)$configuration['paymentsIntegratedApiKey']) === '' || !isset($configuration['paymentsIntegratedAccessToken']) || trim((string)$configuration['paymentsIntegratedAccessToken']) === '' || !isset($configuration['paymentsIntegratedApiSecret']) || trim((string)$configuration['paymentsIntegratedApiSecret']) === '') {
            return [
                'ok' => false,
                'error' => 'The Payments Integrated JWT configuration is incomplete.',
                'configurationRequired' => true
            ];
        }
        // Generate a secure random JWT ID (jti) for the token.
        try {
            $jti = bin2hex(random_bytes(16));
        } catch (Exception $exception) {
            return [
                'ok' => false,
                'error' => 'Unable to generate a secure JWT ID.'
            ];
        }

        $issuedAt = time();
        //One hour lifetime
        $expiresAt = $issuedAt + 3600;

        $jwtHeader = [
            'typ' => 'JWT',
            'alg' => 'HS256'
        ];

        $claims = [
            'apiKey' => $configuration['paymentsIntegratedApiKey'],
            'accessToken' => $configuration['paymentsIntegratedAccessToken'],
            'jti' => $jti,
            'iat' => $issuedAt,
            'exp' => $expiresAt
        ];

        $encodedJwtHeader = json_encode($jwtHeader);
        $encodedClaims = json_encode($claims);

        if ($encodedJwtHeader === false || $encodedClaims === false) {
            return [
                'ok' => false,
                'error' => 'Unable to encode the Payments Integrated JWT.'
            ];
        }

        $encodedJwtHeader = $this->base64UrlEncode($encodedJwtHeader);
        $encodedClaims = $this->base64UrlEncode($encodedClaims);

        $signingInput = $encodedJwtHeader . '.' . $encodedClaims;

        $signature = hash_hmac(
            'sha256',
            $signingInput,
            $configuration['paymentsIntegratedApiSecret'],
            true
        );

        $jwt = $signingInput . '.' . $this->base64UrlEncode($signature);

        return [
            'ok' => true,
            'token' => $jwt,
            'jti' => $jti,
            'issuedAt' => $issuedAt,
            'expiresAt' => $expiresAt
        ];
    }

    // Sends a JSON request to Payments Integrated API
    private function sendPaymentsIntegratedRequest(string $url, array $payload): array {
        
        return $this->sendJsonPostRequest($url, $payload);
    
    }
    
    // Formats a Payments Integrated loadBatch response into a stable frontend result.
    private function formatPaymentsIntegratedResponse(array $requestResult, array $jwtResult, array $payloadResult): array {
    
        $httpStatus = isset($requestResult['httpStatus']) ? (int)$requestResult['httpStatus'] : 0;
        
        # A transport failure means no usable HTTP response was received.
        if (!isset($requestResult['transportOk']) || $requestResult['transportOk'] !== true) {
            $transportError = isset($requestResult['error']) && trim((string)$requestResult['error']) !== '' ? trim((string)$requestResult['error']) : 'Unable to contact the Payments Integrated API.';
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'TRANSPORT_ERROR',
                'error' => $transportError
            ];
        }

        $response = isset($requestResult['response']) && is_array($requestResult['response']) ? $requestResult['response'] : null;

        # The provider was reached but returned a non-success HTTP status.
        if ($httpStatus < 200 || $httpStatus >= 300) {
            $apiError = null;

            if (is_array($response) && isset($response['error']) && trim((string)$response['error']) !== '') {
                $apiError = trim((string)$response['error']);
            } else if (is_array($response) && isset($response['message']) && trim((string)$response['message']) !== '') {
                $apiError = trim((string)$response['message']);
            }

            if ($apiError === null) {
                $apiError = 'The Payments Integrated API rejected the request with HTTP status ' . $httpStatus . '.';
            }

            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'API_ERROR',
                'error' => $apiError
            ];
        }

        # A successful HTTP response must still contain valid JSON.
        if ($response === null) {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'INVALID_RESPONSE',
                'error' => 'The Payments Integrated API returned an invalid JSON response.'
            ];
        }

        # Validate the required top-level loadBatch response fields. array_key_exists() is used because isset() treats null as missing.
        $requiredResponseFields = [
            'jti',
            'status',
            'batchReference',
            'availableBalance',
            'totalFees',
            'totalDeductions',
            'payments'
        ];

        $missingResponseFields = [];

        foreach ($requiredResponseFields as $requiredField) {
            if (!array_key_exists($requiredField, $response)) {
                $missingResponseFields[] = $requiredField;
            }
        }

        if (count($missingResponseFields) > 0) {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'INVALID_RESPONSE',
                'error' => 'The Payments Integrated API response is missing required fields: ' . implode(', ', $missingResponseFields) . '.'
            ];
        }

        if (!is_array($response['payments'])) {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'INVALID_RESPONSE',
                'error' => 'The Payments Integrated API response contains an invalid payments field.'
            ];
        }

        $requestJti = isset($jwtResult['jti']) ? trim((string)$jwtResult['jti']) : '';
        $responseJti = trim((string)$response['jti']);
        $jtiMatches = $requestJti !== '' && hash_equals($requestJti, $responseJti);
        $responseStatus = trim((string)$response['status']);

        if ($requestJti === '') {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'MISSING_REQUEST_JTI',
                'error' => 'The submitted JWT ID is unavailable for response validation.'
            ];
        }

        if ($responseJti === '' || !hash_equals($requestJti, $responseJti)) {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'JTI_MISMATCH',
                'error' => 'The response JWT ID does not match the submitted request.'
            ];
        }

        if ($responseStatus === '') {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'INVALID_RESPONSE',
                'error' => 'The Payments Integrated API response has no status.'
            ];
        }

        $batchReference = trim((string)$response['batchReference']);

        if ($batchReference === '') {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'INVALID_RESPONSE',
                'error' => 'The Payments Integrated API response has no batch reference.'
            ];
        }

        if (!is_numeric($response['availableBalance']) || !is_numeric($response['totalFees']) || !is_numeric($response['totalDeductions'])) {
            return [
                'ok' => false,
                'httpStatus' => $httpStatus,
                'errorType' => 'INVALID_RESPONSE',
                'error' => 'The Payments Integrated API response contains invalid monetary totals.'
            ];
        }

        $totalPayments = null;

        if (array_key_exists('totalPayments', $response) && is_numeric($response['totalPayments'])) {
            $totalPayments = (float)$response['totalPayments'];
        }

        $paymentContexts = isset($payloadResult['paymentContexts']) && is_array($payloadResult['paymentContexts']) ? $payloadResult['paymentContexts'] : [];
        $submittedPayments = isset($payloadResult['payments']) && is_array($payloadResult['payments']) ? $payloadResult['payments'] : [];
        $submittedCustomCounts = [];

        foreach ($submittedPayments as $submittedPayment) {
            if (!is_array($submittedPayment)) {
                continue;
            }

            $submittedCustom = isset($submittedPayment['custom']) ? trim((string)$submittedPayment['custom']) : '';
            if ($submittedCustom === '') {
                continue;
            }

            if (!isset($submittedCustomCounts[$submittedCustom])) {
                $submittedCustomCounts[$submittedCustom] = 0;
            }

            $submittedCustomCounts[$submittedCustom]++;
        }

        $returnedCustomCounts = [];

        foreach ($response['payments'] as $returnedPayment) {
            if (!is_array($returnedPayment)) {
                continue;
            }

            $returnedCustom = isset($returnedPayment['custom']) ? trim((string)$returnedPayment['custom']) : '';

            if ($returnedCustom === '') {
                continue;
            }

            if (!isset($returnedCustomCounts[$returnedCustom])) {
                $returnedCustomCounts[$returnedCustom] = 0;
            }

            $returnedCustomCounts[$returnedCustom]++;
        }

        $paymentResults = [];
        # Warnings describe inconsistencies that should be shown or logged, but do not automatically invalidate an otherwise valid response
        $warnings = [];

        foreach ($response['payments'] as $paymentIndex => $returnedPayment) {
            if (!is_array($returnedPayment)) {

                $paymentResults[] = [
                    'ok' => false,
                    'index' => $paymentIndex,
                    'matched' => false,
                    'payslipId' => null,
                    'employeeId' => null,
                    'employeeName' => null,
                    'employeeSurname' => null,
                    'uniqueReferenceMatches' => false,
                    'canPersist' => false,
                    'supplierCode' => null,
                    'status' => null,
                    'paymentReference' => null,
                    'amount' => null,
                    'fee' => null,
                    'product' => null,
                    'message' => 'The provider returned an invalid payment result.',
                    'uniqueReference' => null,
                    'custom' => null
                ];

                continue;
            }

            $supplierCode = isset($returnedPayment['supplierCode']) ? trim((string)$returnedPayment['supplierCode']) : '';

            $paymentStatus = isset($returnedPayment['status']) ? trim((string)$returnedPayment['status']) : '';

            $uniqueReference = isset($returnedPayment['uniqueReference']) ? trim((string)$returnedPayment['uniqueReference']) : '';
            
            $requiredPaymentFieldsValid = $uniqueReference !== '' && $supplierCode !== '' && $paymentStatus !== '';

            $paymentSuccessful = $requiredPaymentFieldsValid && strcasecmp($paymentStatus, 'Success') === 0;

            # Validating optional response fields
            // Payment reference is returned if status: 'Success'
            $paymentReference = isset($returnedPayment['paymentReference']) ? trim((string)$returnedPayment['paymentReference']): '';

            // Explanatory message from provider for payment failure result
            $paymentMessage = isset($returnedPayment['message']) && trim((string)$returnedPayment['message']) !== '' ? trim((string)$returnedPayment['message']) : null;

            // Once confirmed with provider if paymentRef becomes required for successful payments, uncomment the below:
            // if ($paymentSuccessful && $paymentReference === '') {
            //     $paymentSuccessful = false;
            //     if ($paymentMessage === null) {
            //         $paymentMessage = 'The successful payment response has no payment reference.';
            //     }
            // }

            $returnedCustom = isset($returnedPayment['custom']) ? trim((string)$returnedPayment['custom']) : '';

            $submittedCustomCount = $returnedCustom !== '' && isset($submittedCustomCounts[$returnedCustom]) ? $submittedCustomCounts[$returnedCustom] : 0;

            $returnedCustomCount = $returnedCustom !== '' && isset($returnedCustomCounts[$returnedCustom]) ? $returnedCustomCounts[$returnedCustom] : 0;
        
            $paymentContext = $returnedCustom !== '' && isset($paymentContexts[$returnedCustom]) && is_array($paymentContexts[$returnedCustom]) ? $paymentContexts[$returnedCustom] : null;

            $matched = ($returnedCustom !== '' && $submittedCustomCount === 1 && $returnedCustomCount === 1 && $paymentContext !== null);

            $uniqueReferenceMatches = ($matched === true && $uniqueReference !== '' && isset($paymentContext['uniqueReference']) && hash_equals((string)$paymentContext['uniqueReference'], $uniqueReference));

            $returnedAmount = isset($returnedPayment['amount']) && is_numeric($returnedPayment['amount']) ? trim((string)$returnedPayment['amount']) : null;
            
            $fee = isset($returnedPayment['fee']) && is_numeric($returnedPayment['fee']) ? (float)$returnedPayment['fee'] : null;
            
            $product = isset($returnedPayment['product']) ? trim((string)$returnedPayment['product']) : '';

            if (!$requiredPaymentFieldsValid && $paymentMessage === null) {
                $paymentMessage = 'The provider response is missing the unique reference, payment status or supplier code.';
            }

            $paymentResults[] = [
                'ok' => $paymentSuccessful,
                'index' => $paymentIndex,
                'matched' => $matched,
                'payslipId' => $matched ? (int)$paymentContext['payslipId'] : null,
                'employeeId' => $matched ? (int)$paymentContext['employeeId'] : null,
                'employeeName' => $matched && isset($paymentContext['employeeName']) ? $paymentContext['employeeName'] : null,
                'employeeSurname' => $matched && isset($paymentContext['employeeSurname']) ? $paymentContext['employeeSurname'] : null,
                'uniqueReferenceMatches' => $uniqueReferenceMatches,
                'canPersist' => ($paymentSuccessful && $matched && $uniqueReferenceMatches),
                'supplierCode' => $supplierCode !== '' ? $supplierCode : null,
                'status' => $paymentStatus !== '' ? $paymentStatus : null,
                'paymentReference' => $paymentReference !== '' ? $paymentReference : null,
                'amount' => $returnedAmount,
                'fee' => $fee,
                'product' => $product !== '' ? $product : null,
                'message' => $paymentMessage,
                'uniqueReference' => $uniqueReference !== '' ? $uniqueReference : null,
                'custom' => $returnedCustom !== '' ? $returnedCustom : null
            ];
        }

        $submittedCount = count($submittedPayments);
        $returnedCount = count($paymentResults);

        if ($returnedCount !== $submittedCount) {
            $warnings[] = 'The provider returned ' . $returnedCount . ' payment results for ' . $submittedCount . ' submitted payments.';
        }

        return [
            # ok means a structurally valid loadBatch response was received. Individual payment failures are represented below.
            'ok' => true,
            'httpStatus' => $httpStatus,
            'jti' => $responseJti,
            'jtiMatches' => $jtiMatches,
            'status' => $responseStatus,
            'batchDescription' => isset($payloadResult['batchDescription']) ? trim((string)$payloadResult['batchDescription']) : null,
            'batchReference' => $batchReference,
            'availableBalance' => (float)$response['availableBalance'],
            'totalPayments' => $totalPayments,
            'totalFees' => (float)$response['totalFees'],
            'totalDeductions' => (float)$response['totalDeductions'],
            'summary' => [
                'submitted' => $submittedCount,
                'returned' => $returnedCount
            ],
            'payments' => $paymentResults,
            'warnings' => $warnings
        ];
    }

    // Updates an existing Payments Integrated batch with the provider response.
    private function updatePaymentsIntegratedBatchResponse(int $batchId, array $responseResult, $db): array {
        $providerStatus = isset($responseResult['status']) ? trim((string)$responseResult['status']) : '';

        $batchReference = isset($responseResult['batchReference']) ? trim((string)$responseResult['batchReference']) : '';

        if ($batchId <= 0 || $providerStatus === '') {
            return [
                'ok' => false,
                'error' => 'Complete Payments Integrated batch information is required.'
            ];
        }

        $sqlQuery =
            'UPDATE payments_integrated_batches ' .
            'SET provider_status = $2, ' .
            'batch_reference = $3, ' .
            'local_status = $4, ' .
            'responded_on = CURRENT_TIMESTAMP ' .
            'WHERE id = $1 ' .
            'RETURNING id;';

        $sqlResult = $db->paramQuery($sqlQuery, [$batchId, $providerStatus, $batchReference !== '' ? $batchReference : null, 'RESPONSE_RECEIVED']);

        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Unable to store the Payments Integrated batch response.'
            ];
        }

        $batchRow = $sqlResult->fetchAssociative();

        if ($batchRow === false || !isset($batchRow['id'])) {
            return [
                'ok' => false,
                'error' => 'The Payments Integrated batch response update returned no batch ID.'
            ];
        }

        return [
            'ok' => true,
            'batchId' => (int)$batchRow['id']
        ];
    }

    //Updates supplier code with value returned from Payments Integrated API
    private function updatePaymentsIntegratedSupplierCode(int $supplierId, int $employeeId, string $uniqueReference, string $supplierCode, $db): array {
        $uniqueReference = trim($uniqueReference);
        $supplierCode = trim($supplierCode);

        if ($supplierId <= 0 || $employeeId <= 0 || $uniqueReference === '' || $supplierCode === '') {
            return [
                'ok' => false,
                'error' => 'Complete Payments Integrated supplier information is required.'
            ];
        }

        $sqlQuery =
            'UPDATE payments_integrated_suppliers ' .
            'SET supplier_code = $4 ' .
            'WHERE id = $1 ' .
            'AND employee_id = $2 ' .
            'AND unique_reference = $3 ' .
            'AND (supplier_code IS NULL OR supplier_code = $4) ' .
            'RETURNING id;';

        $sqlResult = $db->paramQuery($sqlQuery, [$supplierId, $employeeId, $uniqueReference, $supplierCode]);

        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Unable to update the Payments Integrated supplier code.'
            ];
        }

        $supplierRow = $sqlResult->fetchAssociative();

        if ($supplierRow === false || !isset($supplierRow['id'])) {
            return [
                'ok' => false,
                'error' => 'The supplier update returned no supplier ID.'
            ];
        }

        return [
            'ok' => true,
            'supplierId' => (int)$supplierRow['id']
        ];
    }

    // Stores one safely correlated Payments Integrated payment result.
    private function updatePaymentsIntegratedBatchPaymentResponse(int $batchId, string $returnedCustom, array $paymentResult, $db): array {
        
        $paymentReference = isset($paymentResult['paymentReference']) && trim((string)$paymentResult['paymentReference']) !== '' ? trim((string)$paymentResult['paymentReference']) : null; 
        $message = isset($paymentResult['message']) && trim((string)$paymentResult['message']) !== '' ? trim((string)$paymentResult['message']) : null; 
        $productServiceType = isset($paymentResult['product']) && trim((string)$paymentResult['product']) !== '' ? trim((string)$paymentResult['product']) : null;
        $paymentStatus = isset($paymentResult['status']) ? trim((string)$paymentResult['status']) : '';
        $returnedCustom = trim($returnedCustom);
        $returnedAmount = null;

        if (array_key_exists('amount', $paymentResult) && $paymentResult['amount'] !== null && trim((string)$paymentResult['amount']) !== '') {
            if (!is_numeric($paymentResult['amount'])) {
                return [
                    'ok' => false,
                    'error' => 'The returned payment amount is invalid.'
                ];
            }
            $returnedAmount = trim((string)$paymentResult['amount']);
        }

        if ($batchId <= 0 || $returnedCustom === '' || $paymentStatus === '') {
            return [
                'ok' => false,
                'error' => 'Complete payment-result information is required.'
            ];
        }

        $sqlQuery =
            'UPDATE payments_integrated_batch_payments ' .
            'SET payment_status = $3, ' .
            'payment_reference = $4, ' .
            'message = $5, ' .
            'product_service_type = $6, ' .
            'returned_amount = $7, ' .
            'local_status = CASE ' .
            'WHEN $7::NUMERIC IS NOT NULL AND amount <> $7::NUMERIC ' .
            'THEN $8 ' .
            'ELSE $9 ' .
            'END, ' .
            'responded_on = CURRENT_TIMESTAMP ' .
            'WHERE batch_id = $1 ' .
            'AND custom = $2 ' .
            'RETURNING id, payslip_id, supplier_id, amount, returned_amount, local_status;';

        $sqlResult = $db->paramQuery($sqlQuery, [$batchId, $returnedCustom, $paymentStatus, $paymentReference, $message, $productServiceType, $returnedAmount, 'RESPONSE_AMOUNT_MISMATCH', 'RESPONSE_RECEIVED']);

        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Unable to update a Payments Integrated payment result.'
            ];
        }

        $resultRow = $sqlResult->fetchAssociative();

        if ($resultRow === false || !isset($resultRow['id'])) {
            return [
                'ok' => false,
                'error' => 'The payment-result update returned no result ID.'
            ];
        }

        return [
            'ok' => true,
            'batchPaymentId' => (int)$resultRow['id'],
            'payslipId' => (int)$resultRow['payslip_id'],
            'supplierId' => (int)$resultRow['supplier_id'],
            'submittedAmount' => (string)$resultRow['amount'],
            'returnedAmount' => $resultRow['returned_amount'] !== null ? (string)$resultRow['returned_amount'] : null,
            'localStatus' => (string)$resultRow['local_status']
        ];
    }

    //
    //Database Transaction Coordinators
    //

    // Persists the complete outgoing submission before contacting the provider.
    private function createPaymentsIntegratedSubmission(int $payrunId, array $batchSettings, array $payloadResult, $db): array {
        $paymentContexts = isset($payloadResult['paymentContexts']) && is_array($payloadResult['paymentContexts']) ? $payloadResult['paymentContexts'] : [];

        if (count($paymentContexts) === 0) {
            return [
                'ok' => false,
                'error' => 'No Payments Integrated payment information was supplied.'
            ];
        }

        if (!$db->startTransaction()) {
            return [
                'ok' => false,
                'error' => 'Unable to start the Payments Integrated submission transaction.'
            ];
        }

        //Supplier creation must be serialized so that concurrent submissions cannot both try to create a mapping for the same employee/reference.
        $lockResult = $db->paramQuery('LOCK TABLE payments_integrated_suppliers IN SHARE ROW EXCLUSIVE MODE;', []);

        if (!$lockResult->isValid()) {
            $db->rollbackTransaction();

            return [
                'ok' => false,
                'error' => 'Unable to lock the Payments Integrated supplier table.'
            ];
        }

        $batchCreationResult = $this->createPaymentsIntegratedBatch($payrunId, $batchSettings, $db);

        if ($batchCreationResult['ok'] !== true) {
            $db->rollbackTransaction();
            return $batchCreationResult;
        }

        $batchId = (int)$batchCreationResult['batchId'];
        $createdPaymentCount = 0;

        foreach ($paymentContexts as $custom => $paymentContext) {
            if (!is_array($paymentContext) || !isset($paymentContext['employeeId']) || !isset($paymentContext['payslipId']) || !isset($paymentContext['uniqueReference']) || !array_key_exists('amount', $paymentContext)) {
                $db->rollbackTransaction();

                return [
                    'ok' => false,
                    'error' => 'One or more of the submitted payments contains incomplete employee or payslip information.'
                ];
            }

            $custom = trim((string)$custom);

            $supplierResult = $this->createOrLoadPaymentsIntegratedSupplier((int)$paymentContext['employeeId'], (string)$paymentContext['uniqueReference'], $db);

            if ($supplierResult['ok'] !== true) {
                $db->rollbackTransaction();
                return $supplierResult;
            }

            $supplierId = (int)$supplierResult['supplierId'];

            $paymentCreationResult = $this->createPaymentsIntegratedBatchPayment($batchId, (int)$paymentContext['payslipId'], $supplierId, $custom, $paymentContext['amount'], $db);

            if ($paymentCreationResult['ok'] !== true) {
                $db->rollbackTransaction();
                return $paymentCreationResult;
            }

            $paymentContexts[$custom]['supplierId'] = $supplierId;
            $paymentContexts[$custom]['supplierCode'] = $supplierResult['supplierCode'];

            $createdPaymentCount++;
        }

        if (!$db->commitTransaction()) {
            $db->rollbackTransaction();

            return [
                'ok' => false,
                'error' => 'Unable to commit the Payments Integrated submission.'
            ];
        }

        return [
            'ok' => true,
            'batchId' => $batchId,
            'paymentContexts' => $paymentContexts,
            'createdPaymentCount' => $createdPaymentCount
        ];
    }

    // Stores a validated Payments Integrated response as one database transaction.
    private function persistPaymentsIntegratedResponse(int $batchId, array $payloadResult, array $responseResult, $db): array {
        if (!isset($responseResult['ok']) || $responseResult['ok'] !== true) {
            return [
                'ok' => false,
                'error' => 'An invalid Payments Integrated response cannot be persisted.'
            ];
        }

        $paymentContexts = isset($payloadResult['paymentContexts']) && is_array($payloadResult['paymentContexts']) ? $payloadResult['paymentContexts'] : [];

        $paymentResults = isset($responseResult['payments']) && is_array($responseResult['payments']) ? $responseResult['payments'] : [];

        if (!$db->startTransaction()) {
            return [
                'ok' => false,
                'error' => 'Unable to start the Payments Integrated database transaction.'
            ];
        }

        $batchStoreResult = $this->updatePaymentsIntegratedBatchResponse($batchId, $responseResult, $db);

        if ($batchStoreResult['ok'] !== true) {
            $db->rollbackTransaction();
            return $batchStoreResult;
        }

        $storedResultCount = 0;
        $skippedResultCount = 0;

        foreach ($paymentResults as $paymentResult) {

            // Never connect an uncorrelated provider result to a local payslip.
            if (!is_array($paymentResult) || !isset($paymentResult['matched']) || $paymentResult['matched'] !== true || !isset($paymentResult['uniqueReferenceMatches']) || $paymentResult['uniqueReferenceMatches'] !== true || !isset($paymentResult['payslipId']) || (int)$paymentResult['payslipId'] <= 0 || !isset($paymentResult['custom'])) {
                $skippedResultCount++;
                continue;
            }

            $custom = trim((string)$paymentResult['custom']);

            $paymentContext = isset($paymentContexts[$custom]) && is_array($paymentContexts[$custom]) ? $paymentContexts[$custom] : null;

            if ($paymentContext === null) {
                $skippedResultCount++;
                continue;
            }

            $supplierCode = isset($paymentResult['supplierCode']) ? trim((string)$paymentResult['supplierCode']) : '';

            if($supplierCode !== ''){
                $updateSupplierCode = $this->updatePaymentsIntegratedSupplierCode((int)$paymentContext['supplierId'], (int)$paymentContext['employeeId'], (string)$paymentContext['uniqueReference'], $supplierCode, $db);

                if ($updateSupplierCode['ok'] !== true) {
                    $db->rollbackTransaction();
                    return $updateSupplierCode;
                }
            }

            $updatePaymentsResponse = $this->updatePaymentsIntegratedBatchPaymentResponse($batchId, $custom, $paymentResult, $db);

            if ($updatePaymentsResponse['ok'] !== true) {
                $db->rollbackTransaction();
                return $updatePaymentsResponse;
            }

            $storedResultCount++;
        }

        if (!$db->commitTransaction()) {
            $db->rollbackTransaction();

            return [
                'ok' => false,
                'error' => 'Unable to commit the Payments Integrated response.'
            ];
        }

        return [
            'ok' => true,
            'batchId' => $batchId,
            'storedResultCount' => $storedResultCount,
            'skippedResultCount' => $skippedResultCount
        ];
    }

    // Creates a local supplier when necessary or returns the matching existing supplier from database.
    private function createOrLoadPaymentsIntegratedSupplier(int $employeeId, string $uniqueReference, $db): array {
        $uniqueReference = trim($uniqueReference);

        if ($employeeId <= 0 || $uniqueReference === '') {
            return [
                'ok' => false,
                'error' => 'Valid Payments Integrated supplier information is required.'
            ];
        }

        $sqlQuery =
            'SELECT id, employee_id, unique_reference, supplier_code, supplier_type ' .
            'FROM payments_integrated_suppliers ' .
            'WHERE employee_id = $1 ' .
            'OR unique_reference = $2;';

        $sqlResult = $db->paramQuery($sqlQuery, [$employeeId, $uniqueReference]);

        if (!$sqlResult->isValid()) {
            return [
                'ok' => false,
                'error' => 'Unable to load the Payments Integrated supplier.'
            ];
        }

        if ($sqlResult->getRowCount() > 1) {
            return [
                'ok' => false,
                'error' => 'Conflicting Payments Integrated supplier entries were found.'
            ];
        }

        if ($sqlResult->getRowCount() === 1) {
            $supplierRow = $sqlResult->fetchAssociative();

            if ($supplierRow === false || !isset($supplierRow['id']) || (int)$supplierRow['employee_id'] !== $employeeId || !hash_equals((string)$supplierRow['unique_reference'], $uniqueReference)) {
                return [
                    'ok' => false,
                    'error' => 'The employee and unique reference belong to different Payments Integrated suppliers.'
                ];
            }

            return [
                'ok' => true,
                'supplierId' => (int)$supplierRow['id'],
                'supplierCode' => $supplierRow['supplier_code'] !== null && trim((string)$supplierRow['supplier_code']) !== '' ? trim((string)$supplierRow['supplier_code']) : null, 
                'created' => false
            ];
        }

        $sqlQuery =
            'INSERT INTO payments_integrated_suppliers (' .
            'employee_id, unique_reference, supplier_code, supplier_type, created_on' .
            ') VALUES (' .
            '$1, $2, NULL, $3, CURRENT_TIMESTAMP' .
            ') RETURNING id;';

        $sqlResult = $db->paramQuery($sqlQuery, [$employeeId, $uniqueReference, 'employee']);

        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Unable to create the Payments Integrated supplier.'
            ];
        }

        $supplierRow = $sqlResult->fetchAssociative();

        if ($supplierRow === false || !isset($supplierRow['id'])) {
            return [
                'ok' => false,
                'error' => 'The supplier insert returned no supplier ID.'
            ];
        }

        return [
            'ok' => true,
            'supplierId' => (int)$supplierRow['id'],
            'supplierCode' => null,
            'created' => true
        ];
    }

    // Creates the local batch in database before submission to the provider.
    private function createPaymentsIntegratedBatch(int $payrunId, array $batchSettings, $db): array {
        $batchDescription = isset($batchSettings['batchDescription']) ? trim((string)$batchSettings['batchDescription']) : '';

        $paymentDate = isset($batchSettings['paymentDate']) ? trim((string)$batchSettings['paymentDate']) : '';

        $payeeReference = isset($batchSettings['paymentReference']) ? trim((string)$batchSettings['paymentReference']) : '';

        $paymentOption = isset($batchSettings['paymentOption']) ? strtoupper(trim((string)$batchSettings['paymentOption'])) : '';

        if ($payrunId <= 0 || $batchDescription === '' || $paymentDate === '' || $payeeReference === '' || !in_array($paymentOption, ['RTC', 'SAMEDAY', 'STANDARD'], true)) {
            return [
                'ok' => false,
                'error' => 'Complete Payments Integrated batch information is required.'
            ];
        }

        $sqlQuery =
            'INSERT INTO payments_integrated_batches (' .
            'payrun_id, batch_description, payment_date, payee_reference, ' .
            'payment_option, local_status, created_on' .
            ') VALUES (' .
            '$1, $2, $3, $4, $5, $6, CURRENT_TIMESTAMP' .
            ') RETURNING id;';

        $sqlResult = $db->paramQuery($sqlQuery, [
            $payrunId,
            $batchDescription,
            $paymentDate,
            $payeeReference,
            $paymentOption,
            'READY'
        ]);

        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Unable to create the Payments Integrated batch.'
            ];
        }

        $batchRow = $sqlResult->fetchAssociative();

        if ($batchRow === false || !isset($batchRow['id'])) {
            return [
                'ok' => false,
                'error' => 'The batch insert returned no batch ID.'
            ];
        }

        return [
            'ok' => true,
            'batchId' => (int)$batchRow['id']
        ];
    }

    // Stores one submitted payment before the provider request is sent.
    private function createPaymentsIntegratedBatchPayment(int $batchId, int $payslipId, int $supplierId, string $custom, $amount, $db): array {
        $custom = trim($custom);
        $amount = trim((string)$amount);

        if ($batchId <= 0 || $payslipId <= 0 || $supplierId <= 0 || $custom === '' || $amount === '' || !is_numeric($amount) || (float)$amount <= 0) {
            return [
                'ok' => false,
                'error' => 'Valid submitted payment information is required.'
            ];
        }

        $sqlQuery =
            'INSERT INTO payments_integrated_batch_payments (' .
            'batch_id, payslip_id, supplier_id, custom, amount, ' .
            'local_status, created_on' .
            ') VALUES (' .
            '$1, $2, $3, $4, $5, $6, CURRENT_TIMESTAMP' .
            ') RETURNING id;';

        $sqlResult = $db->paramQuery($sqlQuery, [$batchId, $payslipId, $supplierId, $custom, $amount, 'READY']);

        if (!$sqlResult->isValid() || $sqlResult->getRowCount() !== 1) {
            return [
                'ok' => false,
                'error' => 'Unable to create a Payments Integrated payment entry in the database.'
            ];
        }

        $paymentRow = $sqlResult->fetchAssociative();

        if ($paymentRow === false || !isset($paymentRow['id'])) {
            return [
                'ok' => false,
                'error' => 'The batch-payment insert returned no payment ID.'
            ];
        }

        return [
            'ok' => true,
            'batchPaymentId' => (int)$paymentRow['id']
        ];
    }

    // Reusable helper for sending JSON POST requests and preserving the HTTP response
    private function sendJsonPostRequest(string $url, array $payload, array $additionalHeaders = []): array {

    if (!function_exists('curl_init')) {
            return [
                'transportOk' => false,
                'httpStatus' => 0,
                'response' => null,
                'rawResponse' => null,
                'error' => 'The PHP cURL extension is not available.'
            ];
        }

        $jsonPayload = json_encode($payload);
        if ($jsonPayload === false) {
            return [
                'transportOk' => false,
                'httpStatus' => 0,
                'response' => null,
                'rawResponse' => null,
                'error' => 'Unable to encode the request as JSON.'
            ];
        }

        $headers = array_merge(['Accept: application/json', 'Content-Type: application/json', 'Content-Length: ' . strlen($jsonPayload)], $additionalHeaders);

        $curlHandle = curl_init($url);

        if ($curlHandle === false) {
            return [
                'transportOk' => false,
                'httpStatus' => 0,
                'response' => null,
                'rawResponse' => null,
                'error' => 'Unable to initialise the HTTP request.'
            ];
        }

        curl_setopt($curlHandle, CURLOPT_POST, true);
        curl_setopt($curlHandle, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curlHandle, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($curlHandle, CURLOPT_TIMEOUT, 30);
        curl_setopt($curlHandle, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curlHandle, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curlHandle, CURLOPT_HTTPHEADER, $headers);

        $responseBody = curl_exec($curlHandle);
        $httpStatus = (int)curl_getinfo(
            $curlHandle,
            CURLINFO_HTTP_CODE
        );

        if ($responseBody === false) {
            $curlError = curl_error($curlHandle);

            if (PHP_VERSION_ID < 80000) {
                curl_close($curlHandle);
            }
            $curlHandle = null;

            return [
                'transportOk' => false,
                'httpStatus' => $httpStatus,
                'response' => null,
                'rawResponse' => null,
                'error' => $curlError !== '' ? $curlError : 'The HTTP request failed.'
            ];
        }

        if (PHP_VERSION_ID < 80000) {
            curl_close($curlHandle);
        }

        $curlHandle = null;

        $decodedResponse = json_decode($responseBody, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'transportOk' => true,
                'httpStatus' => $httpStatus,
                'response' => null,
                'rawResponse' => $responseBody,
                'error' => null
            ];
        }

        return [
            'transportOk' => true,
            'httpStatus' => $httpStatus,
            'response' => $decodedResponse,
            'rawResponse' => null,
            'error' => null
        ];
    }
}
