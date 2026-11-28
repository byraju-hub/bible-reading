"""public/icon-{180,192,512}.png 를 만든다(Pillow). icon.svg 와 같은 모양."""
from pathlib import Path
from PIL import Image, ImageDraw

PUBLIC = Path(__file__).resolve().parent.parent / "public"
S = 2048  # 크게 그린 뒤 줄인다
k = S / 512
img = Image.new("RGB", (S, S), "#2F5B4D")
d = ImageDraw.Draw(img)


def page(x0, x1):
    d.rounded_rectangle([x0 * k, 142 * k, x1 * k, 372 * k], radius=22 * k, outline="#FFFCF6", width=int(22 * k))


page(117, 267)
page(245, 395)
for size in (180, 192, 512):
    img.resize((size, size), Image.LANCZOS).save(PUBLIC / f"icon-{size}.png")
print("ok")
