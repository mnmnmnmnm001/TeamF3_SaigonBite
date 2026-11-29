<div class="grid g2">
  <form method="post" action="index.php?page=login" class="card"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="who" value="customer">
    <h2>Customer log in</h2><label>Phone number or email</label><input name="identifier" required>
    <label>Password</label><input name="password" type="password" required><p><button class="btn">Log in</button></p>
    <p class="muted">Demo: 0901234567 / demo1234 (local) - john@example.com / demo1234 (tourist)</p></form>
  <form method="post" action="index.php?page=login" class="card"><?= \SaigonBite\View\View::csrf($csrf) ?><input type="hidden" name="who" value="staff">
    <h2>Staff log in</h2><label>Email</label><input name="identifier" type="email" required>
    <label>Password</label><input name="password" type="password" required><p><button class="btn green">Log in</button></p>
    <p class="muted">Demo (password demo1234): khoa@saigonbite.example (kitchen, District 1) · ha@saigonbite.example (kitchen, Binh Thanh) · son@saigonbite.example (shipper, District 1) · dat@saigonbite.example (shipper, Binh Thanh) · lan@saigonbite.example (office, complaints) · mai@saigonbite.example (administrator) · bao@saigonbite.example (manager)</p></form>
</div>
