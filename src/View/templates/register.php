<div class="grid g2" style="align-items:start">
  <div class="hero"><h1>Good food.<br>Everyone's invited.</h1>
    <p class="sub">Local customers register with a Vietnamese mobile number. Visitors register with an email address and their passport and can deliver to a hotel.</p></div>
  <form method="post" action="index.php?page=register" class="card"><?= \SaigonBite\View\View::csrf($csrf) ?>
    <h2>Create your account</h2>
    <div class="inline"><label style="margin:0"><input type="radio" name="customer_type" value="LOCAL" <?= ($old['customer_type'] ?? 'LOCAL') === 'LOCAL' ? 'checked' : '' ?>> Local customer</label>
      <label style="margin:0"><input type="radio" name="customer_type" value="TOURIST" <?= ($old['customer_type'] ?? '') === 'TOURIST' ? 'checked' : '' ?>> Visiting Vietnam</label></div>
    <label>Full name</label><input name="name" value="<?= $h($old['name'] ?? '') ?>" required>
    <div data-for="LOCAL"><label>Vietnamese mobile number</label><input name="phone" placeholder="09xx xxx xxx" value="<?= $h($old['phone'] ?? '') ?>"></div>
    <div data-for="TOURIST"><label>Email address</label><input name="email" type="email" value="<?= $h($old['email'] ?? '') ?>">
      <label>Passport number</label><input name="passport" value="<?= $h($old['passport'] ?? '') ?>"></div>
    <label>Password (at least 8 characters)</label><input name="password" type="password" required>
    <p><button class="btn" type="submit">Create account</button></p>
    <p class="muted">Already registered? <a href="index.php?page=login">Log in</a></p>
  </form>
</div>
<script>
(function(){var r=document.querySelectorAll('input[name=customer_type]');function s(){var v=document.querySelector('input[name=customer_type]:checked').value;
document.querySelectorAll('[data-for]').forEach(function(d){d.style.display=d.dataset.for===v?'':'none';});}
r.forEach(function(x){x.addEventListener('change',s);});s();})();
</script>
