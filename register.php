<?php
require_once __DIR__ . '/app/bootstrap.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {

        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $role = (string)($_POST['role'] ?? '');
        $specialty = trim($_POST['specialty'] ?? '');
        $institution = trim($_POST['institution'] ?? '');
        $patientIdInput = trim((string)($_POST['patient_id'] ?? ''));

        if ($name === '') {
            throw new RuntimeException('Name is required.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid email address.');
        }

        if (strlen($password) < 12) {
            throw new RuntimeException('Password must be at least 12 characters.');
        }

        if (!in_array($role, ['Patient', 'Researcher', 'Oncologist'])) {
            throw new RuntimeException('Invalid role.');
        }
        if ($role !== 'Patient' && ($specialty === '' || $institution === '')) {
            throw new RuntimeException('Specialty and institution are required for this role.');
        }

        if (strlen($specialty) > 100 || strlen($institution) > 100) {
            throw new RuntimeException('Specialty and institution must be 100 characters or fewer.');
        }
        $existing = query_one(
            'SELECT UserID FROM AppUser WHERE Email = ?',
            [$email]
        );

        if ($existing) {
            throw new RuntimeException(
                'An account with that email already exists.'
            );
        }

                $linkPatientId = null;
        if ($role === 'Patient' && $patientIdInput !== '') {
            $linkPatientId = int_param($patientIdInput);
            if (!$linkPatientId) {
                throw new RuntimeException('Patient ID must be a positive whole number.');
            }
            $row = query_one('SELECT PatientID, UserID FROM Patient WHERE PatientID = ?', [$linkPatientId]);
            if (!$row) {
                throw new RuntimeException('No patient record exists with that ID.');
            }
            if (!empty($row['UserID'])) {
                throw new RuntimeException('That patient record is already linked to an account.');
            }
        }
        $hash = password_hash($password, PASSWORD_BCRYPT);

                $pdo = db();
        $pdo->beginTransaction();

        $pdo->prepare(
            'INSERT INTO AppUser (Name, Email, Password, Role)
             VALUES (?, ?, ?, ?)'
        )->execute([$name, $email, $hash, $role]);

        if ($role === 'Researcher' || $role === 'Oncologist') {
            $userId = (int)$pdo->lastInsertId();
            $pdo->prepare(
                'INSERT INTO Professional (UserID, Specialty, Institution)
                 VALUES (?, ?, ?)'
            )->execute([$userId, $specialty, $institution]);
        }

                if ($linkPatientId !== null) {
            $userId = (int)$pdo->lastInsertId();
            $upd = $pdo->prepare(
                'UPDATE Patient SET UserID = ? WHERE PatientID = ? AND UserID IS NULL'
            );
            $upd->execute([$userId, $linkPatientId]);
            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('That patient record was just linked to another account.');
            }
        }
        $pdo->commit();

        redirect('login.php');

    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
        $error = $e->getMessage();
    }
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width,initial-scale=1"
    >

    <title>Create Account · OncoAtlas</title>

    <link
        rel="stylesheet"
        href="assets/css/style.css"
    >

    <style>

    #password-strength-wrapper{
        width:100%;
        height:8px;
        background:#2a2a2a;
        border-radius:999px;
        overflow:hidden;
        margin-top:10px;
    }

    #password-strength-bar{
        width:0%;
        height:100%;
        transition:.25s ease;
    }

    #strength-text{
        margin-top:10px;
        font-weight:700;
    }

    #password-rules{
        margin-top:10px;
        padding-left:18px;
        font-size:.9rem;
    }

    #password-rules li{
        margin-bottom:4px;
    }

    .rule-valid{
        color:#22c55e;
    }

    .rule-invalid{
        color:#ef4444;
    }

    </style>

</head>

<body class="login-page">

<div class="login-grid">

    <section class="login-art">

        <a href="index.php" class="brand login-brand">
            <span class="brand-symbol">✳</span>
            <span>
                <strong>onco<span>atlas.</span></strong>
                <small>CANCER GENOMICS</small>
            </span>
        </a>

        <div class="orb orb-one"></div>
        <div class="orb orb-two"></div>

        <div class="login-story">

            <div class="story-kicker">
                <span class="live-dot"></span>
                TCGA PANCANCER ATLAS
            </div>

            <h1>
                Join the<br>
                <em>OncoAtlas</em><br>
                platform.
            </h1>

            <p>
                Create a secure account to access clinical records,
                mutation profiles, gene information and cancer cohort
                analytics.
            </p>

            <div class="story-metrics">
                <div>
                    <b>06</b>
                    <span>Cancer cohorts</span>
                </div>

                <div>
                    <b>2018</b>
                    <span>Atlas edition</span>
                </div>

                <div>
                    <b>01</b>
                    <span>Unified portal</span>
                </div>
            </div>

        </div>

        <small class="story-bottom">
            BIOM9450 · Biomedical &amp; Health Informatics
        </small>

    </section>

    <section class="login-form-side">

        <div class="signin-box">

            <span class="signin-mark">✳</span>
            <span class="overline">NEW ACCOUNT</span>

            <h2>Create Account</h2>

            <p>
                Join the OncoAtlas research workspace.
            </p>

            <?php if ($error): ?>
                <div class="notice error">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" class="form-stack">

                <label>Name</label>
                <input
                    type="text"
                    name="name"
                    required
                >

                <label>Email Address</label>
                <input
                    type="email"
                    name="email"
                    required
                >

                <label>Password</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="12"
                    maxlength="128"
                    required
                >

                <div id="password-strength-wrapper">
                    <div id="password-strength-bar"></div>
                </div>

                <div id="strength-text"></div>

                <ul id="password-rules">
                    <li id="length-rule">✗ 12+ characters</li>
                    <li id="upper-rule">✗ Uppercase letter</li>
                    <li id="lower-rule">✗ Lowercase letter</li>
                    <li id="number-rule">✗ Number</li>
                    <li id="special-rule">✗ Special character</li>
                </ul>

                <label>Role</label>

                <select name="role" required>
                    <option value="">Select role</option>
                    <option value="Patient">Patient</option>
                    <option value="Researcher">Researcher</option>
                    <option value="Oncologist">Oncologist</option>
                </select>
                <div id="patient-fields" class="form-stack" style="display:none;">
    <label>Patient ID number (optional)</label>
    <input type="number" name="patient_id" id="patient_id" min="1" placeholder="e.g. 301">
    <small>If your care team gave you a patient ID, enter it to link your record.</small>
</div>
                <div id="professional-fields" class="form-stack" style="display:none;">
    <label>Specialty</label>
    <input type="text" name="specialty" id="specialty" maxlength="100" placeholder="e.g. Cancer genomics">

    <label>Institution</label>
    <input type="text" name="institution" id="institution" maxlength="100" placeholder="e.g. UNSW Sydney">
</div>

                <button
                    class="button primary button-wide"
                    type="submit"
                >
                    Create Account <span>→</span>
                </button>

            </form>

            <div class="sign-divider">
                ACCOUNT ACCESS
            </div>

            <p class="login-help">
                Already have an account?
                <a href="login.php">
                    Sign in here
                </a>
            </p>

        </div>

    </section>

</div>

<script>

const passwordInput =
document.getElementById('password');

const bar =
document.getElementById('password-strength-bar');

const text =
document.getElementById('strength-text');

passwordInput.addEventListener('input', function(){

    const value = this.value;

    const checks = {
        length: value.length >= 12,
        upper: /[A-Z]/.test(value),
        lower: /[a-z]/.test(value),
        number: /[0-9]/.test(value),
        special: /[^A-Za-z0-9]/.test(value)
    };

    let score = 0;

    Object.values(checks).forEach(v => {
        if(v) score++;
    });

    document.getElementById('length-rule')
        .className = checks.length
        ? 'rule-valid'
        : 'rule-invalid';

    document.getElementById('upper-rule')
        .className = checks.upper
        ? 'rule-valid'
        : 'rule-invalid';

    document.getElementById('lower-rule')
        .className = checks.lower
        ? 'rule-valid'
        : 'rule-invalid';

    document.getElementById('number-rule')
        .className = checks.number
        ? 'rule-valid'
        : 'rule-invalid';

    document.getElementById('special-rule')
        .className = checks.special
        ? 'rule-valid'
        : 'rule-invalid';

    bar.style.width = (score * 20) + '%';

    if(score <= 2){
        bar.style.background = '#ef4444';
        text.textContent = 'Weak Password';
    }
    else if(score <= 4){
        bar.style.background = '#f59e0b';
        text.textContent = 'Medium Password';
    }
    else{
        bar.style.background = '#22c55e';
        text.textContent = 'Strong Password';
    }

});

</script>

</body>
<script>
(function () {
    var role = document.querySelector('select[name="role"]');
    var staff = document.getElementById('professional-fields');
    var patient = document.getElementById('patient-fields');
    var spec = document.getElementById('specialty');
    var inst = document.getElementById('institution');

    function update() {
        var isStaff = role.value === 'Researcher' || role.value === 'Oncologist';
        var isPatient = role.value === 'Patient';
        staff.style.display = isStaff ? '' : 'none';
        patient.style.display = isPatient ? '' : 'none';
        spec.required = isStaff;
        inst.required = isStaff;
    }

    role.addEventListener('change', update);
    update();
})();
</script>
</html>