<script>
  import { post } from '../lib/api.js';
  import { app, prefs, savePrefs, setUser, logout, toast } from '../lib/state.svelte.js';
  import { go } from '../lib/router.svelte.js';

  let profile = $state({ name: app.user.name, email: app.user.email, group_name: app.user.group_name });
  let pw = $state({ current: '', password: '', password2: '' });

  async function saveProfile(e) {
    e.preventDefault();
    try {
      await setUser((await post('/me/save', profile)).user);
      toast('저장했습니다.');
    } catch (err) { toast(err.message); }
  }
  async function changePassword(e) {
    e.preventDefault();
    if (pw.password !== pw.password2) return toast('새 비밀번호 확인이 다릅니다.');
    try {
      await post('/auth/password', pw);
      pw = { current: '', password: '', password2: '' };
      toast('비밀번호를 바꿨습니다.');
    } catch (err) { toast(err.message); }
  }
  async function out() {
    try { await logout(); go('#/login'); } catch (err) { toast(err.message); }
  }
</script>

<h1>내 정보</h1>

<section class="card pad">
  <h2>읽기 설정</h2>
  <p class="label">대조 역본</p>
  <div class="seg">
    {#each [['none', '대조 없음'], ['easy', '쉬운성경'], ['niv', 'NIV']] as [v, l]}
      <button class:on={prefs().compare === v} aria-pressed={prefs().compare === v} onclick={() => savePrefs({ compare: v })}>{l}</button>
    {/each}
  </div>
  <p class="label">글자 크기</p>
  <div class="seg">
    {#each [[15, '작게'], [17, '보통'], [20, '크게'], [23, '아주 크게']] as [v, l]}
      <button class:on={prefs().font === v} aria-pressed={prefs().font === v} onclick={() => savePrefs({ font: v })}>{l}</button>
    {/each}
  </div>
  <p class="label">화면</p>
  <div class="seg">
    {#each [['system', '기기 설정'], ['light', '밝게'], ['dark', '어둡게']] as [v, l]}
      <button class:on={prefs().theme === v} aria-pressed={prefs().theme === v} onclick={() => savePrefs({ theme: v })}>{l}</button>
    {/each}
  </div>
</section>

<section class="card pad">
  <h2>프로필</h2>
  <p class="muted small">아이디 {app.user.username}</p>
  <form onsubmit={saveProfile}>
    <label class="inp">이름<input bind:value={profile.name} required maxlength="50" /></label>
    <label class="inp">소속<input bind:value={profile.group_name} maxlength="50" /></label>
    <label class="inp">이메일 (선택)<input type="email" bind:value={profile.email} maxlength="100" /></label>
    <button class="btn block">저장</button>
  </form>
</section>

<section class="card pad">
  <h2>비밀번호 바꾸기</h2>
  <form onsubmit={changePassword}>
    <label class="inp">현재 비밀번호<input type="password" bind:value={pw.current} required autocomplete="current-password" /></label>
    <label class="inp">새 비밀번호 (8자 이상)<input type="password" bind:value={pw.password} required minlength="8" autocomplete="new-password" /></label>
    <label class="inp">새 비밀번호 확인<input type="password" bind:value={pw.password2} required autocomplete="new-password" /></label>
    <button class="btn ghost block">비밀번호 바꾸기</button>
  </form>
</section>

<button class="btn ghost block" onclick={out}>로그아웃</button>
