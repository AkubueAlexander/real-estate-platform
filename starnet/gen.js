const fs=require('fs');
const {Document,Packer,Paragraph,TextRun,Table,TableRow,TableCell,WidthType,ShadingType,BorderStyle,HeadingLevel,AlignmentType,LevelFormat,PageBreak,Footer,Header,PageNumber}=require('docx');
const courses=require('./courses.js').concat(require('./courses2.js')).concat(require('./courses3.js'));
const ADDR="28 Owerri Road, Asata, Enugu";const PHONE="08022217355";
const NAVY="1F3864",TEAL="2E75B6",LIGHT="DEEAF6",GREEN="548235",GLIGHT="E2EFDA";
const W=9026;
const bd={style:BorderStyle.SINGLE,size:4,color:"BFBFBF"};const borders={top:bd,bottom:bd,left:bd,right:bd};
const cell=(t,w,o={})=>new TableCell({borders,width:{size:w,type:WidthType.DXA},margins:{top:70,bottom:70,left:100,right:100},
 shading:o.fill?{fill:o.fill,type:ShadingType.CLEAR,color:"auto"}:undefined,
 children:[new Paragraph({alignment:o.align,children:[new TextRun({text:t,bold:o.bold,color:o.color,size:o.size||20})]})]});
const p=(t,o={})=>new Paragraph({spacing:{after:o.after??120},alignment:o.align,children:[new TextRun({text:t,bold:o.bold,italics:o.italics,size:o.size,color:o.color})]});
const h=(lvl,t)=>new Paragraph({heading:lvl,children:[new TextRun(t)]});
const h1=t=>h(HeadingLevel.HEADING_1,t),h2=t=>h(HeadingLevel.HEADING_2,t),h3=t=>h(HeadingLevel.HEADING_3,t);
const bl=t=>new Paragraph({numbering:{reference:"bul",level:0},spacing:{after:40},children:[new TextRun(t)]});
const bold=(a,b)=>new Paragraph({numbering:{reference:"bul",level:0},spacing:{after:40},children:[new TextRun({text:a,bold:true}),new TextRun(b)]});
const num=t=>new Paragraph({numbering:{reference:"num",level:0},spacing:{after:40},children:[new TextRun(t)]});
const sp=()=>p("",{after:80});
const hdrRow=(arr,w,fill)=>new TableRow({tableHeader:true,children:arr.map((t,i)=>cell(t,w[i],{fill,bold:true,color:"FFFFFF"}))});
const kv=(rows,fill)=>{const w=[2400,W-2400];return new Table({width:{size:W,type:WidthType.DXA},columnWidths:w,rows:rows.map(r=>new TableRow({children:[cell(r[0],w[0],{fill,bold:true}),cell(r[1],w[1])]}))});};

function cover(kind,c,color){
 return [
  new Paragraph({spacing:{before:1800,after:120},alignment:AlignmentType.CENTER,children:[new TextRun({text:"STARNET ACADEMY",bold:true,size:52,color:NAVY})]}),
  new Paragraph({alignment:AlignmentType.CENTER,spacing:{after:300},border:{bottom:{style:BorderStyle.SINGLE,size:12,color,space:8}},children:[new TextRun({text:kind,size:34,color})]}),
  new Paragraph({alignment:AlignmentType.CENTER,spacing:{before:300,after:100},children:[new TextRun({text:c.code,bold:true,size:40,color:NAVY})]}),
  new Paragraph({alignment:AlignmentType.CENTER,spacing:{after:500},children:[new TextRun({text:c.title,bold:true,size:36,color:NAVY})]}),
  p(`${c.level}  |  ${c.weeks} weeks`,{align:AlignmentType.CENTER,size:24,after:100}),
  p("Academic Year 2026/2027",{align:AlignmentType.CENTER,size:22,after:900}),
  p(ADDR,{align:AlignmentType.CENTER,size:22,after:40,bold:true,color:NAVY}),
  p("Phone: "+PHONE,{align:AlignmentType.CENTER,size:22,after:100,bold:true,color:NAVY}),
  new Paragraph({children:[new PageBreak()]})];
}
function mkdoc(kind,c,children){
 return new Document({
  styles:{default:{document:{run:{font:"Calibri",size:22}}},paragraphStyles:[
   {id:"Heading1",name:"Heading 1",basedOn:"Normal",next:"Normal",quickFormat:true,run:{size:32,bold:true,color:NAVY,font:"Calibri"},paragraph:{spacing:{before:280,after:140},outlineLevel:0,keepNext:true}},
   {id:"Heading2",name:"Heading 2",basedOn:"Normal",next:"Normal",quickFormat:true,run:{size:26,bold:true,color:TEAL,font:"Calibri"},paragraph:{spacing:{before:240,after:100},outlineLevel:1,keepNext:true}},
   {id:"Heading3",name:"Heading 3",basedOn:"Normal",next:"Normal",quickFormat:true,run:{size:23,bold:true,color:NAVY,font:"Calibri"},paragraph:{spacing:{before:160,after:80},outlineLevel:2,keepNext:true}}]},
  numbering:{config:[
   {reference:"bul",levels:[{level:0,format:LevelFormat.BULLET,text:"•",alignment:AlignmentType.LEFT,style:{paragraph:{indent:{left:540,hanging:270}}}}]},
   {reference:"num",levels:[{level:0,format:LevelFormat.DECIMAL,text:"%1.",alignment:AlignmentType.LEFT,style:{paragraph:{indent:{left:540,hanging:270}}}}]}]},
  sections:[{properties:{page:{size:{width:11906,height:16838},margin:{top:1300,bottom:1300,left:1440,right:1440}}},
   headers:{default:new Header({children:[new Paragraph({alignment:AlignmentType.CENTER,border:{bottom:{style:BorderStyle.SINGLE,size:6,color:TEAL,space:4}},children:[new TextRun({text:"STARNET ACADEMY",bold:true,size:18,color:NAVY}),new TextRun({text:`  |  ${ADDR}  |  Tel: ${PHONE}`,size:18,color:"595959"})]})]})},
   footers:{default:new Footer({children:[new Paragraph({alignment:AlignmentType.CENTER,children:[new TextRun({text:`Starnet Academy | ${c.code} ${kind} | Page `,size:18,color:"7F7F7F"}),new TextRun({children:[PageNumber.CURRENT],size:18,color:"7F7F7F"})]})]})},
   children}]});
}
const hrs=c=>Math.max(1,Math.round(c.weeks*6/c.units.length));

function contentDoc(c){
 const ch=cover("Course Content",c,TEAL);
 const contact=c.weeks*6, self=c.weeks*4;
 ch.push(h1("1. Course Overview"));
 ch.push(kv([["Course code",c.code],["Course title",c.title],["Level",c.level],["Duration",`${c.weeks} weeks`],
  ["Contact hours",`About ${contact} hours (6 hours per week of lectures and supervised labs)`],["Self-study hours",`About ${self} hours (4 hours per week)`],
  ["Prerequisites",c.prereq],["Delivery","Instructor-led, practical, with lab work and independent practice"],["Certificate","Starnet Academy Certificate of Completion"]],LIGHT));
 ch.push(sp());
 ch.push(h2("1.1 Learning Outcomes"));
 ch.push(p("By the end of this course, learners will be able to:",{after:60}));
 c.outcomes.forEach(t=>ch.push(bl(t)));
 ch.push(h2("1.2 Tools and Materials Required"));
 c.tools.forEach(t=>ch.push(bl(t)));

 ch.push(h1("2. Course Schedule at a Glance"));
 const w=[800,3100,1000,4126];
 ch.push(new Table({width:{size:W,type:WidthType.DXA},columnWidths:w,rows:[
  hdrRow(["Unit","Topic","Hours","Practical activity"],w,NAVY),
  ...c.units.map((u,i)=>new TableRow({children:[cell(String(i+1),w[0],{fill:i%2?LIGHT:undefined}),cell(u[0],w[1],{fill:i%2?LIGHT:undefined}),cell(String(hrs(c)),w[2],{fill:i%2?LIGHT:undefined}),cell(u[2],w[3],{fill:i%2?LIGHT:undefined})]}))]}));
 ch.push(p("Hours are approximate contact time per unit and may be adjusted by the instructor.",{italics:true,size:18}));

 ch.push(new Paragraph({children:[new PageBreak()]}));
 ch.push(h1("3. Detailed Unit Content"));
 c.units.forEach((u,i)=>{
  ch.push(h2(`Unit ${i+1}: ${u[0]}`));
  ch.push(p(`Suggested time: ${hrs(c)} contact hours`,{italics:true,after:60}));
  ch.push(h3("Topics covered"));
  u[1].split("; ").forEach(t=>ch.push(bl(t)));
  ch.push(h3("Practical activity"));
  ch.push(p(u[2]));
  ch.push(h3("Check your understanding"));
  ch.push(p(u[3]));
 });

 ch.push(h1("4. Assessment"));
 ch.push(p(c.assessment+"."));
 const aw=[4000,2513,2513];
 ch.push(new Table({width:{size:W,type:WidthType.DXA},columnWidths:aw,rows:[
  hdrRow(["Grade","Mark range","Description"],aw,NAVY),
  ...[["Distinction","80% and above","Excellent, independent work"],["Merit","65% to 79%","Good, competent work"],["Pass","50% to 64%","Meets minimum standard"],["Not yet competent","Below 50%","Resit or repeat required"]].map((r,i)=>new TableRow({children:r.map((t,j)=>cell(t,aw[j],{fill:i%2?LIGHT:undefined}))}))]}));
 ch.push(sp());
 ch.push(h2("4.1 Course Policies"));
 ["Attendance of at least 80% is needed to receive a certificate","Assignments must be submitted by the stated deadline; late work may lose marks","All submitted work must be your own; copying and unacknowledged AI-generated work count as academic dishonesty","Lab equipment and software must be used responsibly and according to the academy rules"].forEach(t=>ch.push(bl(t)));
 ch.push(h2("4.2 Recommended Resources"));
 c.resources.forEach(t=>ch.push(bl(t)));
 return mkdoc("Course Content",c,ch);
}

function guideDoc(c){
 const ch=cover("Learning Guide",c,GREEN);
 ch.push(h1("1. Welcome"));
 ch.push(p(`Welcome to ${c.title} at Starnet Academy. This guide helps you plan your study, practise effectively and prepare for assessment. Use it together with the Course Content document and your instructor's notes.`));
 ch.push(h2("1.1 What You Will Achieve"));
 c.outcomes.forEach(t=>ch.push(bl(t)));
 ch.push(h2("1.2 Study Time"));
 ch.push(kv([["Duration",`${c.weeks} weeks`],["In class",`About 6 hours per week`],["On your own",`About 4 hours per week (practice, reading and assignments)`],["Level",c.level],["Before you start",c.prereq]],GLIGHT));
 ch.push(sp());
 ch.push(h2("1.3 What You Need"));
 c.tools.forEach(t=>ch.push(bl(t)));

 ch.push(h1("2. How to Study This Course"));
 ["Attend every session and arrive ready to practise. Most of the learning happens by doing.","After each class, repeat the practical activity on your own without looking at notes.","Keep a learning journal: write what you learned, what confused you and questions for your instructor.","Study in short focused blocks of 30 to 45 minutes with short breaks.","Answer the self-check question for each unit in your own words before the next class.","Ask for help early. Small gaps become big problems in later units.","Work with a study partner to explain concepts to each other."].forEach(t=>ch.push(num(t)));

 ch.push(h1("3. Unit-by-Unit Learning Plan"));
 c.units.forEach((u,i)=>{
  ch.push(h2(`Unit ${i+1}: ${u[0]}`));
  ch.push(kv([["Focus on",u[1].replace(/; /g,", ")],["Practise",u[2]],["Self-check",u[3]],["Suggested self-study","About 3 to 5 hours, including the practice activity"]],GLIGHT));
  ch.push(sp());
  ch.push(p("My notes and questions:",{bold:true,after:40}));
  ch.push(p("_______________________________________________________________________",{after:40}));
  ch.push(p("_______________________________________________________________________",{after:120}));
 });

 ch.push(h1("4. Key Terms"));
 const kw=[2600,W-2600];
 ch.push(new Table({width:{size:W,type:WidthType.DXA},columnWidths:kw,rows:[
  hdrRow(["Term","Meaning"],kw,GREEN),
  ...c.terms.map((t,i)=>{const k=t.indexOf(": ");return new TableRow({children:[cell(t.slice(0,k),kw[0],{bold:true,fill:i%2?GLIGHT:undefined}),cell(t.slice(k+2),kw[1],{fill:i%2?GLIGHT:undefined})]});})]}));
 ch.push(sp());

 ch.push(h1("5. Preparing for Assessment"));
 ch.push(p("Assessment in this course: "+c.assessment+"."));
 ["Start the final project or exam preparation early. Do not wait until the last week.","Redo the practical activities from every unit as revision.","Review your learning journal and the self-check questions.","Read the assignment brief carefully and check that you have met every requirement before submitting.","Test your work. Practical work that does not run or open correctly loses marks.","Keep backups of your work in cloud storage or on a USB drive."].forEach(t=>ch.push(bl(t)));

 ch.push(h1("6. Progress Tracker"));
 ch.push(p("Tick each box when you have completed the unit practice and can answer the self-check question without notes."));
 const tw=[800,4226,1400,1300,1300];
 ch.push(new Table({width:{size:W,type:WidthType.DXA},columnWidths:tw,rows:[
  hdrRow(["Unit","Topic","Practice done","Self-check","Date"],tw,GREEN),
  ...c.units.map((u,i)=>new TableRow({children:[cell(String(i+1),tw[0]),cell(u[0],tw[1]),cell("☐",tw[2],{align:AlignmentType.CENTER}),cell("☐",tw[3],{align:AlignmentType.CENTER}),cell("",tw[4])]}))]}));
 ch.push(sp());
 ch.push(h1("7. Further Learning Resources"));
 c.resources.forEach(t=>ch.push(bl(t)));
 ch.push(h1("8. Getting Help"));
 ["Ask your instructor during or after class","Use the academy computer lab during open hours for extra practice","Form a study group with classmates","Contact the Starnet Academy office for administrative support"].forEach(t=>ch.push(bl(t)));
 return mkdoc("Learning Guide",c,ch);
}

fs.mkdirSync("Course_Content",{recursive:true});fs.mkdirSync("Learning_Guides",{recursive:true});
(async()=>{
 for(const c of courses){
  const n=c.title.replace(/[^A-Za-z0-9]+/g,"_").replace(/_+$/,"");
  fs.writeFileSync(`Course_Content/${c.code}_${n}_Course_Content.docx`,await Packer.toBuffer(contentDoc(c)));
  fs.writeFileSync(`Learning_Guides/${c.code}_${n}_Learning_Guide.docx`,await Packer.toBuffer(guideDoc(c)));
 }
 console.log("done");
})();
