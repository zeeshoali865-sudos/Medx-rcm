<?php

declare(strict_types=1);

require_once __DIR__
    . '/../../config/document-functions.php';

$patientId = (int) ($_GET['patient_id'] ?? 0);

$docPatient = paPatient($patientId);

$docCategoryList = docCategories();

if (!$docCategoryList) {
    http_response_code(403);
    exit('Document upload access denied.');
}

$docPolicies = paInsurance($docPatient);

$docSelectedCategory = (string) (
    $_GET['category'] ?? 'other'
);

$docSelectedInsurance = (int) (
    $_GET['insurance_id'] ?? 0
);

$docSelectedSide = (string) (
    $_GET['side'] ?? 'front'
);

$docError = '';

header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    try {

        $documentId = docUpload(
            $docPatient,
            $_POST,
            $_FILES['document_file'] ?? []
        );

        header(
            'Location: view.php?id=' . $documentId
        );

        exit;

    } catch (PDOException $ex) {

        error_log($ex->getMessage());

        $docError =
            'Database error. Please contact the administrator.';

    } catch (RuntimeException $ex) {

        $docError = $ex->getMessage();

    } catch (Throwable $ex) {

        error_log($ex->getMessage());

        $docError = 'Unable to upload document.';
    }
}

$pageTitle = 'Upload Patient Document';

require __DIR__ . '/../../includes/header.php';

?>

<link rel="stylesheet"
      href="<?= e(BASE_URL) ?>assets/css/documents.css">

<div class="doc-workspace">

    <a class="doc-back"
       href="../patients/view.php?id=<?= $patientId ?>&tab=documents">

        <i data-lucide="arrow-left"></i>
        Back to Patient Account

    </a>

    <section class="doc-hero">

        <div class="doc-icon">
            <i data-lucide="folder-plus"></i>
        </div>

        <div>
            <small>PATIENT DOCUMENT CENTER</small>
            <h1>Upload Patient Document</h1>
            <p>Secure document repository</p>
        </div>

    </section>

    <section class="doc-panel doc-patient">

        <i data-lucide="user-round"></i>

        <div>
            <small>SELECTED PATIENT</small>

            <h3>
                <?= e(
                    $docPatient['first_name'] . ' ' .
                    $docPatient['last_name']
                ) ?>
            </h3>

            <p>
                <?= e($docPatient['patient_number']) ?>
                ·
                <?= e($docPatient['practice_name']) ?>
            </p>
        </div>

    </section>

    <?php if ($docError): ?>

        <div class="doc-error">
            <?= e($docError) ?>
        </div>

    <?php endif; ?>

    <form method="POST"
          enctype="multipart/form-data"
          class="doc-panel doc-form">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_token']) ?>">

        <div class="doc-grid">

            <div class="doc-field">

                <label for="docCategory">
                    Document Category *
                </label>

                <select name="category_id"
                        id="docCategory"
                        required>

                    <?php foreach (
                        $docCategoryList as $category
                    ): ?>

                        <option
                            value="<?= (int) $category['id'] ?>"
                            data-slug="<?= e($category['category_slug']) ?>"
                            <?= $category['category_slug']
                                === $docSelectedCategory
                                ? 'selected' : '' ?>>

                            <?= e($category['category_name']) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="doc-field">

                <label for="docDate">
                    Document Date
                </label>

                <input type="date"
                       name="document_date"
                       id="docDate" value="<?= e(validPatientDate((string)($_GET['document_date'] ?? '')) ? $_GET['document_date'] : '') ?>">

            </div>

        </div>

        <div id="docInsuranceFields"
             class="doc-grid">

            <div class="doc-field">

                <label for="docInsurance">
                    Insurance Policy
                </label>

                <select name="insurance_id"
                        id="docInsurance">

                    <option value="">
                        Select Insurance
                    </option>

                    <?php foreach (
                        $docPolicies as $policy
                    ): ?>

                        <option
                            value="<?= (int) $policy['id'] ?>"
                            <?= $docSelectedInsurance
                                === (int) $policy['id']
                                ? 'selected' : '' ?>>

                            <?= e(
                                $policy['payer_name'] . ' - ' .
                                $policy['member_id']
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="doc-field">

                <label for="docSide">
                    Insurance Card Side
                </label>

                <select name="card_side"
                        id="docSide">

                    <option value="front"
                        <?= $docSelectedSide === 'front'
                            ? 'selected' : '' ?>>
                        Front Side
                    </option>

                    <option value="back"
                        <?= $docSelectedSide === 'back'
                            ? 'selected' : '' ?>>
                        Back Side
                    </option>

                </select>

            </div>

        </div>

        <div class="doc-field">

            <label for="docTitle">
                Document Title *
            </label>

            <input type="text"
                   name="document_title"
                   id="docTitle"
                   maxlength="200"
                   placeholder="Enter document title"
                   required>

        </div>

        <label class="doc-dropzone"
               id="docDropzone">

            <i data-lucide="cloud-upload"></i>

            <strong>Choose Patient Document</strong>

            <span>
                Drag and drop or click to browse
            </span>

            <small>
                PDF, JPG, PNG · Maximum 10 MB
            </small>

            <input type="file"
                   name="document_file"
                   id="docFile"
                   accept=".pdf,.jpg,.jpeg,.png"
                   required>

        </label>

        <div id="docFileInfo"
             class="doc-file-info"
             hidden>
        </div>

        <div class="doc-field">

            <label for="docDescription">
                Description
            </label>

            <textarea name="description"
                      id="docDescription"
                      maxlength="5000"
                      rows="4"
                      placeholder="Additional document information"></textarea>

        </div>

        <div class="doc-security">

            <i data-lucide="shield-check"></i>

            Private storage. Test mode only.
            Upload synthetic documents.

        </div>

        <div class="doc-actions">

            <a class="doc-btn"
               href="../patients/view.php?id=<?= $patientId ?>">

                Cancel

            </a>

            <button type="submit"
                    class="doc-btn doc-primary">

                <i data-lucide="upload"></i>
                Upload Document

            </button>

        </div>

    </form>

</div>

<script src="<?= e(BASE_URL) ?>assets/js/documents.js"></script>

<?php

require __DIR__ . '/../../includes/footer.php';