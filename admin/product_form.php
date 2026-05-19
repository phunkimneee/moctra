<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

$editId   = (int)($_GET['id'] ?? 0);
$isEdit   = $editId > 0;
$product  = null;
$errors   = [];

if ($isEdit) {
    $st = $conn->prepare("SELECT * FROM products WHERE id=? LIMIT 1");
    $st->bind_param('i', $editId);
    $st->execute();
    $product = $st->get_result()->fetch_assoc();
    if (!$product) { header('Location: products.php'); exit(); }
}

$cats = $conn->query("SELECT * FROM categories ORDER BY sort_order")->fetch_all(MYSQLI_ASSOC);

/* ── POST ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name      = trim($_POST['name'] ?? '');
    $catId     = (int)($_POST['category_id'] ?? 0);
    $price     = (int)($_POST['price'] ?? 0);
    $priceOld  = (int)($_POST['price_old'] ?? 0) ?: null;
    $costPrice = max(0, (int)($_POST['cost_price'] ?? 0));
    $origin    = trim($_POST['origin'] ?? '');
    $weight    = trim($_POST['weight'] ?? '');
    $type      = trim($_POST['type'] ?? '');
    $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
    $isNew     = isset($_POST['is_new']) ? 1 : 0;
    $desc      = trim($_POST['description'] ?? '');

    /* Validate */
    if (!$name)   $errors[] = 'Tên sản phẩm không được để trống.';
    if (!$catId)  $errors[] = 'Vui lòng chọn danh mục.';
    if ($price <= 0) $errors[] = 'Giá bán phải lớn hơn 0.';
    if ($costPrice > 0 && $costPrice >= $price) $errors[] = 'Giá vốn phải nhỏ hơn giá bán.';

    /* Image upload */
    $imageName = $product['image'] ?? '';
    if (!empty($_FILES['image']['name'])) {
        $file    = $_FILES['image'];
        $ext          = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed      = ['jpg','jpeg','png','webp','gif'];
        $allowedMime  = ['image/jpeg','image/png','image/webp','image/gif'];
        $detectedMime = mime_content_type($file['tmp_name']);
        if (!in_array($ext, $allowed) || !in_array($detectedMime, $allowedMime)) {
            $errors[] = 'Định dạng ảnh không hợp lệ (jpg, png, webp, gif).';
        } elseif ($file['size'] > MAX_IMAGE_SIZE) {
            $errors[] = 'Ảnh tối đa 5MB.';
        } else {
            $newName   = 'product_' . time() . '_' . rand(100,999) . '.' . $ext;
            $uploadDir = dirname(__DIR__) . '/images/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            if (move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) {
                if ($isEdit && !empty($product['image']) && $product['image'] !== $newName) {
                    $oldPath = $uploadDir . $product['image'];
                    if (is_file($oldPath)) @unlink($oldPath);
                }
                $imageName = $newName;
            } else {
                $errors[] = 'Upload ảnh thất bại.';
            }
        }
    }

    if (empty($errors)) {
        if ($isEdit) {
            $st = $conn->prepare("UPDATE products SET name=?,category_id=?,price=?,price_old=?,cost_price=?,origin=?,weight=?,type=?,is_featured=?,is_new=?,image=?,description=? WHERE id=?");
            $st->bind_param('siiiisssiissi', $name,$catId,$price,$priceOld,$costPrice,$origin,$weight,$type,$isFeatured,$isNew,$imageName,$desc,$editId);
            $st->execute();
            header('Location: products.php?updated=1');
        } else {
            $st = $conn->prepare("INSERT INTO products (name,category_id,price,price_old,cost_price,origin,weight,type,is_featured,is_new,image,description,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())");
            $st->bind_param('siiiisssiiss', $name,$catId,$price,$priceOld,$costPrice,$origin,$weight,$type,$isFeatured,$isNew,$imageName,$desc);
            $st->execute();
            header('Location: products.php?added=1');
        }
        exit();
    }

    /* Re-fill trên lỗi */
    $product = array_merge($product ?? [], compact('name','catId','price','priceOld','origin','weight','type','isFeatured','isNew','desc','imageName'));
    $product['category_id'] = $catId;
    $product['price_old']   = $priceOld;
    $product['cost_price']  = $costPrice;
    $product['is_featured'] = $isFeatured;
    $product['is_new']      = $isNew;
    $product['description'] = $desc;
    $product['image']       = $imageName;
}

$pageTitle  = $isEdit ? 'Sửa sản phẩm' : 'Thêm sản phẩm';
$activePage = 'products';
$breadcrumb = [['label'=>'Sản phẩm','url'=>'products.php'],['label'=>$pageTitle]];
$typeLabels = ['la'=>'Trà lá rời','tui_loc'=>'Trà túi lọc','bot'=>'Bột trà nghiền','hop_qua'=>'Hộp quà'];

$extraHead = <<<'STYLE'
<script>window.tailwind = { config: { corePlugins: { preflight: false } } }</script>
<script src="https://cdn.tailwindcss.com"></script>
<style>
/* ── Override FA icon global colour inside form ── */
#pfForm i.fa-solid,
#pfForm i.fa-regular { color: inherit !important; margin-right: 0 !important; }

/* ── Toggle Switch ── */
.toggle-sw { position:relative; display:inline-block; width:44px; height:24px; flex-shrink:0; }
.toggle-sw input { opacity:0; width:0; height:0; position:absolute; }
.toggle-track {
  position:absolute; top:0; left:0; right:0; bottom:0;
  background:#e5e7eb; border-radius:9999px; cursor:pointer;
  transition:background .2s;
}
.toggle-track::before {
  content:''; position:absolute;
  width:18px; height:18px; border-radius:50%;
  background:#fff; left:3px; top:3px;
  box-shadow:0 1px 3px rgba(0,0,0,.25);
  transition:transform .2s;
}
.toggle-sw input:checked + .toggle-track { background:#059669; }
.toggle-sw input:checked + .toggle-track::before { transform:translateX(20px); }

/* ── Upload Zone ── */
.upload-zone {
  border: 2px dashed #d1d5db;
  border-radius: 12px;
  text-align: center;
  cursor: pointer;
  transition: border-color .2s, background .2s;
  position: relative;
  min-height: 186px;
  display: flex; align-items: center; justify-content: center;
  overflow: hidden;
}
.upload-zone:hover { border-color: #059669; background: #f0fdf4; }
.upload-zone.drag-over { border-color: #059669; background: #ecfdf5; border-style:solid; }
.upload-zone.has-image { border-style: solid; border-color: #e5e7eb; padding: 0; cursor: default; }
.upload-zone.has-image:hover { background: transparent; border-color: #e5e7eb; }
.upload-preview-img { width:100%; height:200px; object-fit:cover; display:block; }
.upload-remove-btn {
  position:absolute; top:8px; right:8px;
  width:28px; height:28px; border-radius:50%;
  background:rgba(0,0,0,.45); color:#fff;
  border:none; cursor:pointer;
  display:flex; align-items:center; justify-content:center;
  font-size:14px; line-height:1;
  transition:background .15s;
  z-index:2;
}
.upload-remove-btn:hover { background:rgba(220,38,38,.85); }

/* ── Price input ── */
.price-wrap { position:relative; }
.price-wrap input { padding-right:40px !important; }
.price-suffix {
  position:absolute; right:11px; top:50%; transform:translateY(-50%);
  font-size:13px; font-weight:600; color:#9ca3af; pointer-events:none; user-select:none;
}
.price-display { font-size:11.5px; color:#059669; font-weight:600; margin-top:4px; min-height:16px; letter-spacing:.01em; }

/* ── Section dim (empty state) ── */
.pf-section { transition: opacity .3s ease, filter .3s ease; }
.pf-dimmed  { opacity:.38; filter:grayscale(.3); pointer-events:none; }

/* ── Sticky action bar ── */
#pfStickyBar {
  position: fixed; bottom: 0;
  left: var(--sidebar-w, 240px); right: 0;
  background: rgba(255,255,255,.95);
  backdrop-filter: blur(8px);
  -webkit-backdrop-filter: blur(8px);
  border-top: 1px solid #f3f4f6;
  padding: 13px 28px;
  display: flex; justify-content: flex-end; align-items: center; gap: 10px;
  z-index: 85;
  box-shadow: 0 -4px 24px rgba(0,0,0,.07);
}

/* ── Save btn animations ── */
@keyframes savePulse {
  0%   { box-shadow: 0 0 0 0 rgba(5,150,105,.45); }
  70%  { box-shadow: 0 0 0 12px rgba(5,150,105,0); }
  100% { box-shadow: 0 0 0 0 rgba(5,150,105,0); }
}
.btn-save-anim { animation: savePulse .65s ease; }

/* ── Grid responsive ── */
@media (max-width: 920px) {
  #pfGrid { grid-template-columns: 1fr !important; }
}
</style>
STYLE;

include 'includes/header.php';
?>

<?php foreach ($errors as $e): ?>
<div class="alert alert-error">
  <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
  <?= htmlspecialchars($e) ?>
</div>
<?php endforeach; ?>

<form method="POST" enctype="multipart/form-data" id="pfForm">

  <!-- ─── 2-col grid ─── -->
  <div id="pfGrid" class="grid gap-8 pb-28" style="grid-template-columns:1fr 356px;align-items:start">

    <!-- ══ LEFT COLUMN ══ -->
    <div class="flex flex-col gap-6">

      <!-- Card: Thông tin sản phẩm -->
      <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex items-center gap-2.5">
          <span class="w-7 h-7 rounded-lg bg-emerald-50 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-cube" style="font-size:12px;color:#059669"></i>
          </span>
          <span class="text-xs font-bold text-gray-500 uppercase tracking-widest">Thông tin sản phẩm</span>
        </div>
        <div class="p-6 space-y-5">

          <!-- Tên sản phẩm -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1.5">
              Tên sản phẩm <span class="text-red-500 ml-0.5">*</span>
            </label>
            <input type="text" name="name" id="pfName" required autocomplete="off"
              class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-lg outline-none transition-all
                     focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 placeholder:text-gray-400"
              value="<?= htmlspecialchars($product['name'] ?? '') ?>"
              placeholder="Ví dụ: Trà Shan Tuyết Mộc Châu 200g">
          </div>

          <!-- Danh mục + Dạng sản phẩm -->
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                Danh mục <span class="text-red-500 ml-0.5">*</span>
              </label>
              <select name="category_id" required
                class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-lg outline-none
                       transition-all focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 bg-white text-gray-700">
                <option value="">-- Chọn danh mục --</option>
                <?php foreach ($cats as $c): ?>
                  <option value="<?= $c['id'] ?>" <?= ($product['category_id'] ?? 0) == $c['id'] ? 'selected':'' ?>>
                    <?= htmlspecialchars($c['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="block text-sm font-semibold text-gray-700 mb-1.5">Dạng sản phẩm</label>
              <select name="type"
                class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-lg outline-none
                       transition-all focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 bg-white text-gray-700">
                <option value="">-- Chọn dạng --</option>
                <?php foreach ($typeLabels as $v => $l): ?>
                  <option value="<?= $v ?>" <?= ($product['type'] ?? '') === $v ? 'selected':'' ?>>
                    <?= $l ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <!-- Xuất xứ + Trọng lượng -->
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-semibold text-gray-700 mb-1.5">Xuất xứ</label>
              <input type="text" name="origin" autocomplete="off"
                class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-lg outline-none
                       transition-all focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 placeholder:text-gray-400"
                value="<?= htmlspecialchars($product['origin'] ?? '') ?>"
                placeholder="Thái Nguyên, Việt Nam">
            </div>
            <div>
              <label class="block text-sm font-semibold text-gray-700 mb-1.5">Trọng lượng</label>
              <input type="text" name="weight" autocomplete="off"
                class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-lg outline-none
                       transition-all focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 placeholder:text-gray-400"
                value="<?= htmlspecialchars($product['weight'] ?? '') ?>"
                placeholder="200g, 500g">
            </div>
          </div>

          <!-- Mô tả -->
          <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Mô tả sản phẩm</label>
            <textarea name="description" rows="5"
              class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-lg outline-none resize-y
                     transition-all focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20
                     placeholder:text-gray-400 min-h-[120px]"
              placeholder="Mô tả chi tiết hương vị, cách pha, nguồn gốc..."><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
          </div>

        </div>
      </div>

      <!-- Card: Thông tin giá -->
      <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden pf-section" id="secPrice">
        <div class="px-6 py-4 border-b border-gray-50 flex items-center gap-2.5">
          <span class="w-7 h-7 rounded-lg bg-emerald-50 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-tag" style="font-size:12px;color:#059669"></i>
          </span>
          <span class="text-xs font-bold text-gray-500 uppercase tracking-widest">Thông tin giá</span>
        </div>
        <div class="p-6">
          <div class="grid grid-cols-3 gap-5">

            <!-- Giá bán -->
            <div>
              <label class="block text-sm font-bold text-gray-800 mb-1.5">
                Giá bán <span class="text-red-500">*</span>
              </label>
              <div class="price-wrap">
                <input type="number" name="price" id="pfPrice" required min="0" step="1000"
                  class="w-full px-3.5 py-2.5 text-sm font-semibold border border-gray-200 rounded-lg outline-none
                         transition-all focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 placeholder:text-gray-400"
                  value="<?= (int)($product['price'] ?? 0) ?>" placeholder="250000">
                <span class="price-suffix">đ</span>
              </div>
              <div class="price-display" id="dispPrice"></div>
            </div>

            <!-- Giá cũ -->
            <div>
              <label class="block text-sm font-bold text-gray-700 mb-1.5 flex items-center gap-1">
                Giá cũ
                <span title="Điền để hiển thị badge Sale, để trống nếu không sale"
                  class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-gray-100 text-gray-400
                         text-xs cursor-help hover:bg-gray-200 transition-colors">?</span>
              </label>
              <div class="price-wrap">
                <input type="number" name="price_old" id="pfPriceOld" min="0" step="1000"
                  class="w-full px-3.5 py-2.5 text-sm font-semibold border border-gray-200 rounded-lg outline-none
                         transition-all focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 placeholder:text-gray-400"
                  value="<?= $product['price_old'] ? (int)$product['price_old'] : '' ?>" placeholder="350000">
                <span class="price-suffix">đ</span>
              </div>
              <div class="price-display" id="dispPriceOld"></div>
            </div>

            <!-- Giá vốn -->
            <div>
              <label class="block text-sm font-semibold text-gray-600 mb-1.5 flex items-center gap-1">
                Giá vốn
                <span title="Nội bộ — dùng tính lợi nhuận, khách không thấy"
                  class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-gray-100 text-gray-400
                         text-xs cursor-help hover:bg-gray-200 transition-colors">?</span>
              </label>
              <div class="price-wrap">
                <input type="number" name="cost_price" id="pfCost" min="0" step="1000"
                  class="w-full px-3.5 py-2.5 text-sm border border-gray-200 rounded-lg outline-none
                         transition-all focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 placeholder:text-gray-400"
                  value="<?= (int)($product['cost_price'] ?? 0) ?: '' ?>" placeholder="180000">
                <span class="price-suffix">đ</span>
              </div>
              <div class="price-display" id="dispCost"></div>
            </div>

          </div>
        </div>
      </div>

    </div><!-- /LEFT -->

    <!-- ══ RIGHT COLUMN ══ -->
    <div class="flex flex-col gap-6">

      <!-- Card: Hình ảnh -->
      <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-50 flex items-center gap-2.5">
          <span class="w-7 h-7 rounded-lg bg-emerald-50 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-image" style="font-size:12px;color:#059669"></i>
          </span>
          <span class="text-xs font-bold text-gray-500 uppercase tracking-widest">Hình ảnh sản phẩm</span>
        </div>
        <div class="p-5">

          <!-- Upload Zone -->
          <div id="uploadZone" class="upload-zone <?= !empty($product['image']) ? 'has-image' : '' ?>">

            <?php if (!empty($product['image'])): ?>
              <img id="uploadPreviewImg"
                src="../images/<?= htmlspecialchars($product['image']) ?>"
                onerror="this.src='../images/logo.png'"
                class="upload-preview-img" alt="">
              <button type="button" class="upload-remove-btn" id="btnRemoveImg"
                onclick="pfResetUpload()" title="Thay ảnh">
                <i class="fa-solid fa-xmark"></i>
              </button>

            <?php else: ?>
              <div id="uploadPlaceholder" class="py-6 px-4 pointer-events-none">
                <i class="fa-solid fa-cloud-arrow-up block text-center mb-3" style="font-size:36px;color:#d1d5db"></i>
                <p class="text-sm font-medium text-gray-500 mb-1">
                  Kéo thả ảnh hoặc <span class="text-emerald-600 font-semibold">click để tải lên</span>
                </p>
                <p class="text-xs text-gray-400">JPG, PNG, WebP · Tối đa 5MB</p>
              </div>
              <img id="uploadPreviewImg" src="" class="upload-preview-img hidden" alt="">
              <button type="button" class="upload-remove-btn hidden" id="btnRemoveImg"
                onclick="pfResetUpload()" title="Xóa ảnh">
                <i class="fa-solid fa-xmark"></i>
              </button>
            <?php endif; ?>

          </div>

          <input type="file" name="image" accept="image/*" id="imgInput" class="hidden"
            <?= !$isEdit ? 'required' : '' ?>>

          <p class="text-xs text-gray-400 mt-3 text-center">
            <?= $isEdit ? 'Để trống giữ nguyên ảnh cũ · JPG, PNG, WebP · 5MB' : 'JPG, PNG, WebP, GIF · Tối đa 5MB' ?>
          </p>
        </div>
      </div>

      <!-- Card: Nhãn hiển thị (Toggle Switches) -->
      <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden pf-section" id="secTags">
        <div class="px-6 py-4 border-b border-gray-50 flex items-center gap-2.5">
          <span class="w-7 h-7 rounded-lg bg-emerald-50 flex items-center justify-center flex-shrink-0">
            <i class="fa-solid fa-certificate" style="font-size:12px;color:#059669"></i>
          </span>
          <span class="text-xs font-bold text-gray-500 uppercase tracking-widest">Nhãn hiển thị</span>
        </div>
        <div class="p-5 space-y-1">

          <!-- is_featured -->
          <label for="cbFeatured"
            class="flex items-center gap-4 p-3.5 rounded-xl cursor-pointer hover:bg-gray-50 transition-colors select-none">
            <span class="toggle-sw">
              <input type="checkbox" name="is_featured" value="1" id="cbFeatured"
                <?= ($product['is_featured'] ?? 0) ? 'checked':'' ?>>
              <span class="toggle-track"></span>
            </span>
            <div class="flex-1 min-w-0">
              <div class="text-sm font-semibold text-gray-700">⭐ Sản phẩm nổi bật</div>
              <div class="text-xs text-gray-400 mt-0.5">Xuất hiện trong section đặc biệt, hiển thị badge "Nổi bật"</div>
            </div>
          </label>

          <!-- is_new -->
          <label for="cbNew"
            class="flex items-center gap-4 p-3.5 rounded-xl cursor-pointer hover:bg-gray-50 transition-colors select-none">
            <span class="toggle-sw">
              <input type="checkbox" name="is_new" value="1" id="cbNew"
                <?= ($product['is_new'] ?? 0) ? 'checked':'' ?>>
              <span class="toggle-track"></span>
            </span>
            <div class="flex-1 min-w-0">
              <div class="text-sm font-semibold text-gray-700">🆕 Sản phẩm mới</div>
              <div class="text-xs text-gray-400 mt-0.5">Hiển thị badge "Mới" trên card sản phẩm ở trang chủ</div>
            </div>
          </label>

        </div>
      </div>

    </div><!-- /RIGHT -->

  </div><!-- /pfGrid -->

  <!-- ── Sticky Action Bar ── -->
  <div id="pfStickyBar">
    <span class="text-xs text-gray-400 mr-auto hidden sm:block">
      <?= $isEdit ? 'Đang chỉnh sửa: <strong class="text-gray-600">' . htmlspecialchars($product['name'] ?? '') . '</strong>' : 'Sản phẩm mới' ?>
    </span>
    <a href="products.php" class="btn btn-ghost" style="height:40px;padding:0 18px;font-size:14px;border-radius:9px">
      <i class="fa-solid fa-xmark" style="font-size:12px;color:inherit;margin-right:6px"></i>
      Hủy
    </a>
    <button type="submit" id="pfSaveBtn" class="btn btn-primary"
      style="height:40px;padding:0 28px;font-size:14px;border-radius:10px;min-width:148px;
             transition:transform .15s, box-shadow .2s">
      <svg viewBox="0 0 24 24" style="width:15px;height:15px;flex-shrink:0">
        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
        <polyline points="17 21 17 13 7 13 7 21"/>
        <polyline points="7 3 7 8 15 8"/>
      </svg>
      <?= $isEdit ? 'Lưu thay đổi' : 'Thêm sản phẩm' ?>
    </button>
  </div>

</form>

<script>
(function () {
  'use strict';

  /* ══ Upload Zone ══ */
  var zone        = document.getElementById('uploadZone');
  var imgInput    = document.getElementById('imgInput');
  var previewImg  = document.getElementById('uploadPreviewImg');
  var removeBtn   = document.getElementById('btnRemoveImg');
  var placeholder = document.getElementById('uploadPlaceholder');

  zone.addEventListener('click', function () {
    if (!zone.classList.contains('has-image')) imgInput.click();
  });

  function showPreview(url) {
    zone.classList.add('has-image');
    previewImg.src = url;
    previewImg.classList.remove('hidden');
    if (placeholder) placeholder.style.display = 'none';
    if (removeBtn) removeBtn.classList.remove('hidden');
  }

  window.pfResetUpload = function () {
    zone.classList.remove('has-image');
    previewImg.src = '';
    previewImg.classList.add('hidden');
    if (placeholder) placeholder.style.display = '';
    if (removeBtn) removeBtn.classList.add('hidden');
    imgInput.value = '';
  };

  imgInput.addEventListener('change', function () {
    var f = this.files[0];
    if (f) showPreview(URL.createObjectURL(f));
  });

  /* Drag & Drop */
  zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('drag-over'); });
  zone.addEventListener('dragleave', function () { zone.classList.remove('drag-over'); });
  zone.addEventListener('drop', function (e) {
    e.preventDefault();
    zone.classList.remove('drag-over');
    var f = e.dataTransfer.files[0];
    if (!f || !f.type.startsWith('image/')) return;
    try {
      var dt = new DataTransfer();
      dt.items.add(f);
      imgInput.files = dt.files;
    } catch(err) {}
    showPreview(URL.createObjectURL(f));
  });

  /* ══ Currency Format ══ */
  function fmtVnd(n) {
    n = parseInt(n) || 0;
    if (n <= 0) return '';
    return new Intl.NumberFormat('vi-VN').format(n) + ' ₫';
  }
  function bindPrice(inputId, dispId) {
    var inp = document.getElementById(inputId);
    var disp = document.getElementById(dispId);
    if (!inp || !disp) return;
    function upd() { disp.textContent = fmtVnd(inp.value); }
    inp.addEventListener('input', upd);
    upd();
  }
  bindPrice('pfPrice',    'dispPrice');
  bindPrice('pfPriceOld', 'dispPriceOld');
  bindPrice('pfCost',     'dispCost');

  /* ══ Empty State Dimming ══ */
  var pfName = document.getElementById('pfName');
  var dimTargets = document.querySelectorAll('.pf-section');

  function updateDim() {
    var ok = pfName && pfName.value.trim().length > 0;
    dimTargets.forEach(function (s) {
      s.classList.toggle('pf-dimmed', !ok);
    });
  }
  if (pfName) {
    pfName.addEventListener('input', updateDim);
    updateDim();
  }

  /* ══ Save Button — hover lift + submit anim ══ */
  var saveBtn = document.getElementById('pfSaveBtn');
  if (saveBtn) {
    saveBtn.addEventListener('mouseenter', function () {
      this.style.transform = 'translateY(-2px)';
      this.style.boxShadow = '0 6px 20px rgba(5,150,105,.35)';
    });
    saveBtn.addEventListener('mouseleave', function () {
      this.style.transform = '';
      this.style.boxShadow = '';
    });
    saveBtn.addEventListener('mousedown', function () { this.style.transform = 'scale(.97)'; });
    saveBtn.addEventListener('mouseup',   function () { this.style.transform = 'translateY(-2px)'; });
  }

  document.getElementById('pfForm').addEventListener('submit', function () {
    if (saveBtn) {
      saveBtn.classList.add('btn-save-anim');
      saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" style="margin-right:8px;color:inherit"></i>'
                        + '<?= $isEdit ? 'Đang lưu...' : 'Đang thêm...' ?>';
      saveBtn.disabled = true;
    }
  });

})();
</script>

<?php include 'includes/footer.php'; ?>
