<?php
/**
 * footer.php — site footer. Self-contained (its own CSS, no Tailwind needed).
 * Include at the end of a page, just before </body>.
 */
$__cats = db_rows("SELECT name, slug FROM categories WHERE is_active = 1 ORDER BY sort_order, name LIMIT 5");
$__here = basename($_SERVER['PHP_SELF']);
$__socials = array_filter((array)site_cfg('social', []));
?>
<style>
  .sf, .sf *, .sf *::before, .sf *::after { box-sizing: border-box; }
  .sf { margin-top: auto; background: #3d2518; color: #F5EDE8; font-family: 'DM Sans', sans-serif; }
  .sf a { color: inherit; text-decoration: none; }
  .sf ul { list-style: none; margin: 0; padding: 0; }
  .sf-in { max-width: 80rem; margin: 0 auto; padding: 4rem 1.5rem 1.6rem; }
  .sf-grid { display: grid; grid-template-columns: 1.3fr .8fr .8fr 1.2fr; gap: 2.5rem; }
  .sf-brand { display: flex; align-items: center; gap: .7rem; margin-bottom: 1.1rem; }
  .sf-logo { width: 38px; height: 38px; border-radius: 10px; background: #F4C430; display: flex; align-items: center; justify-content: center; }
  .sf-logo img { width: 30px; height: 30px; }
  .sf-name { font-family: 'Playfair Display', serif; font-size: 1.25rem; font-weight: 700; color: #F4C430; }
  .sf p { margin: 0; font-size: .88rem; line-height: 1.65; color: rgba(245,237,232,.7); }
  .sf h4 { font-family: 'Playfair Display', serif; font-size: 1.05rem; font-weight: 600; color: #F4C430; margin: 0 0 1.1rem; }
  .sf li + li { margin-top: .7rem; }
  .sf li a { font-size: .88rem; color: rgba(245,237,232,.75); transition: color .2s; }
  .sf li a:hover { color: #F4C430; }
  .sf-social { display: flex; gap: .6rem; margin-top: 1.3rem; }
  .sf-social a { width: 36px; height: 36px; border-radius: 50%; background: rgba(255,255,255,.1); display: flex; align-items: center; justify-content: center; transition: all .2s; }
  .sf-social a:hover { background: #F4C430; color: #3d2518; }
  .sf-form { display: flex; flex-direction: column; gap: .7rem; margin-top: 1rem; }
  .sf-form input[type=email] { width: 100%; padding: .75rem 1rem; border-radius: 10px; border: 1px solid rgba(255,255,255,.18); background: rgba(255,255,255,.1); color: #fff; font: inherit; font-size: .88rem; outline: none; }
  .sf-form input[type=email]::placeholder { color: rgba(255,255,255,.45); }
  .sf-form input[type=email]:focus { border-color: #F4C430; background: rgba(255,255,255,.15); }
  .sf-form button { padding: .75rem 1rem; border-radius: 10px; border: 0; background: #F4C430; color: #3d2518; font: inherit; font-size: .88rem; font-weight: 600; cursor: pointer; transition: background .2s; }
  .sf-form button:hover { background: #e0b22a; }
  .sf-bottom { margin-top: 3rem; padding-top: 1.4rem; border-top: 1px solid rgba(255,255,255,.1); display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; font-size: .78rem; color: rgba(245,237,232,.5); }
  .sf-bottom a:hover { color: #F4C430; }
  .sf-bottom div { display: flex; gap: 1.2rem; }
  @media (max-width: 900px) { .sf-grid { grid-template-columns: 1fr 1fr; } }
  @media (max-width: 560px) { .sf-grid { grid-template-columns: 1fr; gap: 2rem; } .sf-in { padding-top: 3rem; } }
</style>

<footer class="sf">
  <div class="sf-in">
    <div class="sf-grid">

      <div>
        <a class="sf-brand" href="home.php">
          <span class="sf-logo"><img src="../../Project Assets/favicon-thread.svg" alt=""></span>
          <span class="sf-name">Saffron Thread</span>
        </a>
        <p>Simple, soulful dishes that connect you to the flavors and memories that matter.</p>
        <div class="sf-social">
          <?php foreach ($__socials as $net => $url): ?>
            <a href="<?= e($url) ?>" target="_blank" rel="noopener" aria-label="<?= e($net) ?>"><i class="bi bi-<?= e($net) ?>"></i></a>
          <?php endforeach; ?>
        </div>
      </div>

      <div>
        <h4>Explore</h4>
        <ul>
          <li><a href="home.php">Home</a></li>
          <li><a href="recipes.php">All Recipes</a></li>
          <!-- <li><a href="blog.php">Blog</a></li> -->
          <li><a href="about.php">About Us</a></li>
          <li><a href="contacts.php">Contact</a></li>
        </ul>
      </div>

      <div>
        <h4>Categories</h4>
        <ul>
          <?php foreach ($__cats as $c): ?>
            <li><a href="recipes.php?category=<?= e($c['slug']) ?>"><?= e($c['name']) ?></a></li>
          <?php endforeach; ?>
          <?php if (!$__cats): ?><li><a href="recipes.php">Browse recipes</a></li><?php endif; ?>
        </ul>
      </div>

      <div>
        <h4>Stay in the loop</h4>
        <p>New recipes and cooking tips, straight to your inbox.</p>
        <form class="sf-form" action="newsletter.php" method="POST">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="return" value="<?= e($__here) ?>">
          <input type="text" name="company_url" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
          <input type="email" name="email" required placeholder="Your email address" aria-label="Email address">
          <button type="submit">Subscribe</button>
        </form>
      </div>
    </div>

    <div class="sf-bottom">
      <span>&copy; <?= date('Y') ?> The Saffron Thread. All rights reserved.</span>
      <div><a href="privacy.php">Privacy</a><a href="terms.php">Terms</a></div>
    </div>
  </div>
</footer>