<script>
  import { post } from '../lib/api.js';
  import { app, toast } from '../lib/state.svelte.js';
  import { MOODS } from '../lib/game.js';
  import Buddy from './Buddy.svelte';

  let busy = $state('');

  /** 긴 변 480px 로 줄여 보낸다. WebP 를 못 만드는 브라우저는 PNG */
  async function shrink(file) {
    const img = await createImageBitmap(file);
    const scale = Math.min(1, 480 / Math.max(img.width, img.height));
    const c = document.createElement('canvas');
    c.width = Math.round(img.width * scale);
    c.height = Math.round(img.height * scale);
    c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
    const webp = c.toDataURL('image/webp', 0.88);
    return webp.startsWith('data:image/webp') ? webp : c.toDataURL('image/png');
  }
  async function save(mood, image) {
    busy = mood;
    try {
      app.characters = (await post('/admin/character', image === null ? { mood } : { mood, image })).characters;
      toast(image === null ? '기본 그림으로 바꿨습니다.' : '그림을 올렸습니다.');
    } catch (e) {
      toast(e.message);
    } finally {
      busy = '';
    }
  }
  async function pick(mood, e) {
    const file = e.target.files[0];
    e.target.value = '';
    if (!file) return;
    try { await save(mood, await shrink(file)); } catch { toast('그림 파일을 읽지 못했습니다.'); }
  }
</script>

<section class="card pad">
  <h2>캐릭터 그림</h2>
  <p class="muted small">캐릭터 버전에서 상황별로 나오는 그림입니다. 배경이 투명한 PNG나 WebP를 권합니다. 올리지 않은 표정은 기본 그림이 나옵니다. 로그인한 회원에게만 보입니다.</p>
  <ul class="moods">
    {#each MOODS as [mood, label]}
      <li>
        <Buddy {mood} size={84} />
        <b>{label}</b>
        <label class="mini">{busy === mood ? '올리는 중…' : '그림 고르기'}<input class="sr" type="file" accept="image/png,image/webp,image/jpeg" disabled={!!busy} onchange={(e) => pick(mood, e)} /></label>
        {#if app.characters?.[mood]}<button class="linkbtn" disabled={!!busy} onclick={() => save(mood, null)}>지우기</button>{/if}
      </li>
    {/each}
  </ul>
</section>
