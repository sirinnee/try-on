# Live glasses try-on: starter

One page that opens the phone's front camera, finds the face with MediaPipe Face Landmarker, and draws a glasses picture on it in real time. It has no server, no database and no cost.

## Files

```
index.html               the whole app (HTML + CSS + JavaScript)
frames/classic-black.png sample frames (drawn, not real products)
frames/round-tortoise.png
frames/aviator-gold.png
```

## 1. Test it on your computer

The camera only works on `https://` or on `localhost`.

1. Put `index.html` and the `frames` folder in one folder.
2. Open a terminal in that folder and run one of these:
   ```
   python3 -m http.server 8000
   ```
   or
   ```
   npx serve .
   ```
3. Open `http://localhost:8000` in Chrome and allow the camera.

## 2. Put it online for free (GitHub Pages)

1. On github.com, click **New repository**. Name it, for example, `try-on`. Choose **Public**, then **Create repository**.
2. Click **uploading an existing file**, then drag in `index.html` and the `frames` folder. Click **Commit changes**.
3. Open **Settings** > **Pages**.
4. Under **Branch**, pick `main` and `/ (root)`, then click **Save**.
5. Wait a minute and refresh. The page shows your link, for example `https://YOUR-NAME.github.io/try-on/`.
6. Open that link on your phone and allow the camera.

## 3. Change it for a shop

Everything is at the top of the script in `index.html`, in the **SETTINGS** block:

- `SHOP.name`: the shop name shown at the top.
- `SHOP.whatsapp`: the shop's number with the country code and no `+`, for example `216XXXXXXXX`.
- `FRAMES`: one line per frame, with its name, price and picture file.

## 4. Make frame pictures

- Take the photo straight from the front, at eye level.
- Remove the background so the PNG is transparent.
- Put the picture on a **1000 x 400 px** canvas, with the two lens centres at about **275 px and 725 px across** and **200 px down**. Each frame then fits without tuning.
- If one looks too big or too small, change its `width` (try 1.45 to 1.70). If it sits too high or too low, change `up` (for example 0.05 or -0.05).

## 5. Put it on Instagram

- Add the GitHub Pages link to the shop's bio.
- In a Story, add the **Link** sticker with the same link, and say "Try our frames live".

## How it works

- MediaPipe gives 478 points on the face for every video frame.
- Points **33** and **263** are the outer corners of the eyes. Their middle is where the glasses go, the distance between them sets the size, and the line between them sets the tilt.
- The values are smoothed a little so the glasses don't shake (`SMOOTH` in the code).
- The picture is mirrored, like a real mirror.
- **Photo** shares the picture or downloads it, and **Commander sur WhatsApp** opens WhatsApp with a message naming the frame.

## Next steps when you want them

- A shop page that reads its frames from a JSON file, so one code base serves many shops (`?shop=optique-soleil`).
- Background removal in the browser when a shop uploads a photo.
- Simple stats: try-ons and WhatsApp clicks per frame.
