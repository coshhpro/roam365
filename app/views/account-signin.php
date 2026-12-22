<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">My eSIMs</p>
    <h1>Sign in to see your eSIMs</h1>
    <p class="lead">Get your QR code again, check how much data you have left and top up. No password needed: we'll email you a code.</p>
  </div>
</section>
<section class="section tight">
  <div class="wrap">
    <div class="card account-signin">
      <?php if ($step === 'code'): ?>
        <form method="post" action="/account" class="stack-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="verify">
          <?php if ($err): ?><p class="alert"><?= e($err) ?></p><?php else: ?><p class="alert ok">We've emailed a 6-digit code to <strong><?= e($pending) ?></strong>. It can take a minute to arrive, so check your junk folder too.</p><?php endif; ?>
          <label>Your code<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus class="code-input" placeholder="123456"></label>
          <button class="btn btn-block" type="submit">Sign in</button>
        </form>
        <form method="post" action="/account" class="center small">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="restart">
          <button type="submit" class="linkish">Use a different email or send a new code</button>
        </form>
      <?php else: ?>
        <form method="post" action="/account" class="stack-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="send">
          <?php if ($err): ?><p class="alert"><?= e($err) ?></p><?php endif; ?>
          <label>The email you used to buy your eSIM<input name="email" type="email" autocomplete="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>"></label>
          <button class="btn btn-block" type="submit">Email me a code</button>
          <p class="small muted">Bought an eSIM before? It'll be waiting for you when you sign in with the same email.</p>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
