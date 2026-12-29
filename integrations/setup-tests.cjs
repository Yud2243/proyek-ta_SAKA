'use strict';
// Read-only, pinned test sources. Never reset an existing checkout.
const path = require('node:path');
const fs = require('node:fs');
const {execFileSync} = require('node:child_process');
const repos = {
  "souvenir-pernikahan": [
    "Yud2243/souvenir-pernikahan",
    "main",
    "dea7e75f70533bc12069057e5c978024cc6427dd"
  ],
  "hampers-lebaran": [
    "laudyaregina32-art/hampers-lebaran",
    "main",
    "f734dde1ae15bb4d2f1528ca40f57dce49ea4df8"
  ],
  "parcel-lebaran": [
    "fidarahmawanti-bit/parcel-lebaran",
    "main",
    "b48c5a675657357fdf2fbcb16c55754201758c21"
  ],
  "goodebag-custom": [
    "Devaliana04/goodebag-custom",
    "main",
    "fd739a30a400afbfab47aa4742c115c53a070466"
  ],
  "souvenir-wisudaa": [
    "napis115/souvenir-wisudaa",
    "master",
    "e1034a5cdb7f082fcc86ff23a5a01c9226554b5b"
  ],
  "website-lebaran": [
    "samidgtg101/website-lebaran",
    "main",
    "8ea629776f80c92f648e3a0cedffbbce76a0110b"
  ],
  "totebag": [
    "Akbar-website/totebag",
    "main",
    "343400ae2502c9009fb91bb7f3d1cf161380d89c"
  ]
};
for (const [name,[full,branch,sha]] of Object.entries(repos)) {
  const directory = path.join(__dirname,name);
  if (fs.existsSync(directory)) {
    console.log('Using existing fixture',name);
    continue;
  }
  execFileSync('git',['clone','--no-checkout','--single-branch','--branch',branch,'https://github.com/'+full+'.git',directory],{stdio:'inherit'});
  execFileSync('git',['checkout','--detach',sha],{cwd:directory,stdio:'inherit'});
}
const script = 'scripts/saka-build.cjs';
const baseline = path.join(__dirname,'souvenir-pernikahan-verification',script);
if (!fs.existsSync(baseline)) {
  const data = execFileSync('git',['show','a9844eadcb649181d4b9227cac15eaba72ddea54:'+script],{cwd:path.join(__dirname,'souvenir-pernikahan')});
  fs.mkdirSync(path.dirname(baseline),{recursive:true});
  fs.writeFileSync(baseline,data,{flag:'wx'});
}
