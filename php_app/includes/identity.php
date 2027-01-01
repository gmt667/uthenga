<?php
/** A business owner's identity: the fields, their checks, and keeping the ID number private. */

const UTHENGA_ID_TYPES = ['national_id' => 'National ID', 'passport' => 'Passport', 'drivers_licence' => "Driver's licence"];
const UTHENGA_NATIONALITIES = ['Malawian', 'Zambian', 'Mozambican', 'Tanzanian', 'Zimbabwean', 'South African', 'Kenyan', 'Ugandan', 'Rwandan', 'Burundian', 'Congolese', 'Ethiopian', 'Nigerian', 'Ghanaian', 'British', 'American', 'Indian', 'Pakistani', 'Chinese', 'Lebanese', 'German', 'Dutch', 'French'];

/** UTHENGA_DATA_KEY if set; otherwise a key made once and kept in storage/, which the web cannot read. */
function uthenga_data_key(): string
{
    $key = (string) uthenga_env('UTHENGA_DATA_KEY', '');
    if ($key === '') {
        $file = __DIR__ . '/../storage/data.key';
        if (!is_file($file)) {
            $handle = @fopen($file, 'x');
            if ($handle) { fwrite($handle, bin2hex(random_bytes(32))); fclose($handle); @chmod($file, 0600); }
        }
        $key = trim((string) @file_get_contents($file));
    }
    if (strlen($key) < 32) throw new RuntimeException('ID numbers cannot be saved yet. Please contact Uthenga.');
    return hash('sha256', $key, true);
}

function uthenga_seal(string $plain): string
{
    $iv = random_bytes(12);
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', uthenga_data_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $cipher);
}

function uthenga_unseal(?string $sealed): string
{
    $raw = base64_decode((string) $sealed, true);
    if ($raw === false || strlen($raw) < 29) return '';
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', uthenga_data_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
}

/** Lets us notice the same ID number on two businesses without reading either. */
function uthenga_identity_mark(string $number): string
{
    return hash_hmac('sha256', 'id|' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $number)), uthenga_data_key());
}

/** @return array{0: array<string,string>, 1: string[]} the cleaned fields and what is wrong with them */
function uthenga_identity_input(array $post): array
{
    $in = [];
    foreach (['nationality', 'id_type', 'id_number', 'date_of_birth', 'district', 'business_reg_number', 'tax_number'] as $key) $in[$key] = trim((string) ($post[$key] ?? ''));
    $in['id_number'] = strtoupper(preg_replace('/\s+/', '', $in['id_number']));
    $errors = [];
    if ($in['nationality'] === '' || mb_strlen($in['nationality']) > 60) $errors[] = 'Choose your nationality.';
    if (!isset(UTHENGA_ID_TYPES[$in['id_type']])) $errors[] = 'Choose which ID you are giving.';
    if (!preg_match('/^[A-Z0-9\-\/]{5,30}$/', $in['id_number'])) $errors[] = 'Enter the ID number as it is printed: 5 to 30 letters and digits.';
    $born = DateTimeImmutable::createFromFormat('!Y-m-d', $in['date_of_birth']);
    if (!$born || $born > new DateTimeImmutable('-18 years') || $born < new DateTimeImmutable('-110 years')) $errors[] = 'Give your date of birth. You must be 18 or older to sell on Uthenga.';
    if ($in['district'] === '') $errors[] = 'Say which district you are in.';
    return [$in, $errors];
}

function uthenga_identity_save(string $vendorId, array $in): void
{
    dbExecute(
        'UPDATE vendor_profiles SET nationality = ?, id_type = ?, id_number_enc = ?, id_last4 = ?, date_of_birth = ?, district = ?, business_reg_number = ?, tax_number = ? WHERE vendor_id = ?',
        [$in['nationality'], $in['id_type'], uthenga_seal($in['id_number']), substr($in['id_number'], -4), $in['date_of_birth'], mb_substr($in['district'], 0, 60),
         $in['business_reg_number'] !== '' ? mb_substr($in['business_reg_number'], 0, 80) : null, $in['tax_number'] !== '' ? mb_substr($in['tax_number'], 0, 40) : null, $vendorId]
    );
    if (uthenga_column_exists('vendor_profiles', 'id_hash')) dbExecute('UPDATE vendor_profiles SET id_hash = ? WHERE vendor_id = ?', [uthenga_identity_mark($in['id_number']), $vendorId]);
}

/** The identity fields, shared by sign-up and by the page that completes an older account. */
function uthenga_identity_fields(array $old): void
{
    $v = static fn(string $k): string => e((string) ($old[$k] ?? ''));
    ?>
    <label class="form-label" for="nationality">Nationality</label>
    <input class="form-control" id="nationality" name="nationality" list="nationalities" required maxlength="60" value="<?= $v('nationality') ?>">
    <datalist id="nationalities"><?php foreach (UTHENGA_NATIONALITIES as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?></datalist>
    <label class="form-label" for="id_type">Kind of ID</label>
    <select class="form-control" id="id_type" name="id_type" required><?php foreach (UTHENGA_ID_TYPES as $key => $label): ?><option value="<?= $key ?>"<?= ($old['id_type'] ?? '') === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    <label class="form-label" for="id_number">ID number</label>
    <input class="form-control" id="id_number" name="id_number" required maxlength="30" autocomplete="off" value="<?= $v('id_number') ?>">
    <label class="form-label" for="date_of_birth">Date of birth</label>
    <input class="form-control" type="date" id="date_of_birth" name="date_of_birth" required value="<?= $v('date_of_birth') ?>">
    <label class="form-label" for="district">District</label>
    <input class="form-control" id="district" name="district" required maxlength="60" placeholder="Lilongwe" value="<?= $v('district') ?>">
    <label class="form-label" for="business_reg_number">Business registration number, if you have one</label>
    <input class="form-control" id="business_reg_number" name="business_reg_number" maxlength="80" value="<?= $v('business_reg_number') ?>">
    <label class="form-label" for="tax_number">Taxpayer number (TPIN), if you have one</label>
    <input class="form-control" id="tax_number" name="tax_number" maxlength="40" value="<?= $v('tax_number') ?>">
    <?php
}
