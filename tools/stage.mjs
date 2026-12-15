// 빌드 결과 + 서버 파일 + 본문 → build/br (cafe24 ~/www/br 에 그대로 올리는 모양)
import { cpSync, rmSync, mkdirSync, existsSync, readFileSync, writeFileSync } from 'node:fs';

const out = 'build/br';
const keep = existsSync(`${out}/api/config.php`);
if (keep) cpSync(`${out}/api/config.php`, 'build/config.keep.php');
rmSync(out, { recursive: true, force: true });
mkdirSync(out, { recursive: true });
cpSync('dist', out, { recursive: true });
cpSync('server', out, {
  recursive: true,
  filter: (s) => !/[\/](config\.php|sessions)$/.test(s),
});
// 캐릭터 그림(characters/, git 제외)이 있으면 서버 자료로 함께 올린다
if (existsSync('characters')) cpSync('characters', `${out}/data/characters`, { recursive: true });
if (keep) {
  cpSync('build/config.keep.php', `${out}/api/config.php`);
  rmSync('build/config.keep.php');
}
// 카카오톡 등 미리보기: 절대 주소가 필요한데 서버 주소는 공개 저장소에 두지 않으므로,
// 환경 변수 BR_PUBLIC_URL(끝에 / 포함, 예: https://서버/br/)이 있을 때만 빌드 결과에 넣는다.
const site = process.env.BR_PUBLIC_URL;
if (!site) console.warn('※ BR_PUBLIC_URL 이 없어 카카오톡 공유 미리보기 정보가 빠집니다. 서버에 올릴 빌드라면 환경 변수를 지정하고 다시 실행하세요.');
if (site) {
  const f = `${out}/index.html`;
  const og = [
    ['og:type', 'website'], ['og:site_name', '성경통독'],
    ['og:title', '성경통독 | 성경 한 권을 날마다, 함께'],
    ['og:description', '읽고 열매를 받고, 서로 선물하며 함께 읽는 무료 성경 통독 프로그램'],
    ['og:url', site], ['og:image', `${site}share.jpg`],
    ['og:image:width', '1200'], ['og:image:height', '630'],
  ].map(([k, v]) => `  <meta property="${k}" content="${v}">`).join('\n');
  writeFileSync(f, readFileSync(f, 'utf8').replace('</head>', `${og}\n</head>`));
}
console.log(`→ ${out}`);
