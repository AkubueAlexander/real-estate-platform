const fs=require('fs');
const {Document,Packer,Paragraph,TextRun,Table,TableRow,TableCell,WidthType,ShadingType,BorderStyle,HeadingLevel,AlignmentType,LevelFormat,PageBreak,Footer,Header,PageNumber,TableOfContents}=require('docx');
const old={ICT101:"Foundation",ICT102:"Foundation",ICT103:"Technical Support",ICT104:"Creative",ICT105:"Software and Web",ICT106:"Software and Web",ICT107:"Software and Web",ICT108:"Networking and Security",ICT109:"Networking and Security",ICT110:"Networking and Security",ICT111:"Software and Web",ICT112:"Data and AI",ICT113:"Business ICT",ICT114:"Data and AI"};
const C=require('./courses.js').concat(require('./courses2.js')).concat(require('./courses3.js')).map(c=>({...c,pathway:c.pathway||old[c.code]}));
const ADDR="28 Owerri Road, Asata, Enugu",PHONE="08022217355";
const NAVY="1F3864",TEAL="2E75B6",LIGHT="DEEAF6",W=9026;
const b={style:BorderStyle.SINGLE,size:4,color:"BFBFBF"};const borders={top:b,bottom:b,left:b,right:b};
const cell=(t,w,o={})=>new TableCell({borders,width:{size:w,type:WidthType.DXA},margins:{top:70,bottom:70,left:100,right:100},
 shading:o.fill?{fill:o.fill,type:ShadingType.CLEAR,color:"auto"}:undefined,
 children:[new Paragraph({children:[new TextRun({text:t,bold:o.bold,color:o.color,size:o.size||20})]})]});
const p=(t,o={})=>new Paragraph({spacing:{after:o.after??120},alignment:o.align,children:[new TextRun({text:t,bold:o.bold,italics:o.italics,size:o.size,color:o.color})]});
const h1=t=>new Paragraph({heading:HeadingLevel.HEADING_1,children:[new TextRun(t)]});
const h2=t=>new Paragraph({heading:HeadingLevel.HEADING_2,children:[new TextRun(t)]});
const h3=t=>new Paragraph({heading:HeadingLevel.HEADING_3,children:[new TextRun(t)]});
const bl=t=>new Paragraph({numbering:{reference:"bul",level:0},spacing:{after:40},children:[new TextRun(t)]});
const nl=t=>new Paragraph({numbering:{reference:"num",level:0},spacing:{after:40},children:[new TextRun(t)]});
const hdr=(a,w,f)=>new TableRow({tableHeader:true,children:a.map((t,i)=>cell(t,w[i],{fill:f,bold:true,color:"FFFFFF"}))});
const ch=[];
ch.push(new Paragraph({spacing:{before:2000,after:200},alignment:AlignmentType.CENTER,children:[new TextRun({text:"STARNET ACADEMY",bold:true,size:64,color:NAVY})]}));
ch.push(new Paragraph({alignment:AlignmentType.CENTER,spacing:{after:200},border:{bottom:{style:BorderStyle.SINGLE,size:12,color:TEAL,space:8}},children:[new TextRun({text:"ICT Course Catalogue and Course Outlines",size:36,color:TEAL})]}));
ch.push(p("Information and Communication Technology Programmes",{align:AlignmentType.CENTER,size:26,after:500}));
ch.push(p("Academic Year 2026/2027",{align:AlignmentType.CENTER,size:24,after:800}));
ch.push(p(ADDR,{align:AlignmentType.CENTER,size:24,bold:true,color:NAVY,after:40}));
ch.push(p("Phone: "+PHONE,{align:AlignmentType.CENTER,size:24,bold:true,color:NAVY,after:300}));
ch.push(p("Document status: Draft for review",{align:AlignmentType.CENTER,size:22,italics:true}));
ch.push(new Paragraph({children:[new PageBreak()]}));
ch.push(new Paragraph({children:[new TextRun({text:"Contents",bold:true,size:32,color:NAVY})],spacing:{after:200}}));
ch.push(new TableOfContents("Contents",{hyperlink:true,headingStyleRange:"1-2"}));
ch.push(new Paragraph({children:[new PageBreak()]}));

ch.push(h1("1. ICT Courses That Can Be Offered"));
ch.push(p(`Starnet Academy can offer the following ${C.length} short, skills-based ICT courses. They are grouped into pathways so that a learner can start at the foundation level and progress to specialist training.`));
const cw=[900,3700,1400,1000,2026];
ch.push(new Table({width:{size:W,type:WidthType.DXA},columnWidths:cw,rows:[hdr(["Code","Course","Level","Duration","Pathway"],cw,NAVY),
 ...C.map((c,r)=>new TableRow({children:[c.code,c.title,c.level,c.weeks+" weeks",c.pathway].map((t,i)=>cell(t,cw[i],{fill:r%2?LIGHT:undefined}))}))]}));
ch.push(p("",{after:80}));
ch.push(h2("1.1 Suggested Learning Pathways"));
[["Office and Digital Skills: ","ICT101, ICT102, ICT114"],
 ["Technical Support and Systems: ","ICT101, ICT103, ICT108, ICT118, ICT109"],
 ["Software and Web Development: ","ICT101, ICT106, ICT107, ICT105, ICT115, ICT116, ICT117, ICT111, ICT121"],
 ["Creative and Marketing: ","ICT101, ICT104, ICT119, ICT113, ICT114"],
 ["Data and Cloud: ","ICT102, ICT107, ICT112, ICT106, ICT120, ICT110"],
 ["Artificial Intelligence: ","ICT114, ICT122, ICT124, ICT125, ICT126, ICT106, ICT120, ICT123, ICT127"]].forEach(([a,x])=>ch.push(new Paragraph({numbering:{reference:"bul",level:0},spacing:{after:40},children:[new TextRun({text:a,bold:true}),new TextRun(x)]})));

ch.push(new Paragraph({children:[new PageBreak()]}));
ch.push(h1("2. General Programme Information"));
ch.push(h2("2.1 Delivery Mode"));
ch.push(p("Classes are practical and instructor-led, with about 30% theory and 70% hands-on lab work. Each course runs in two or three sessions per week of two to three hours. Evening, weekend and online options can be arranged."));
ch.push(h2("2.2 Entry Requirements"));
["Beginner courses: basic reading and writing skills, no prior computer experience needed","Intermediate courses: ICT101 or equivalent basic computer experience","Advanced courses: completion of the relevant prerequisite course or an entry assessment"].forEach(t=>ch.push(bl(t)));
ch.push(h2("2.3 Assessment and Grading"));
const aw=[4000,2513,2513];
ch.push(new Table({width:{size:W,type:WidthType.DXA},columnWidths:aw,rows:[hdr(["Component","Weight","Notes"],aw,NAVY),
 ...[["Continuous assessment (quizzes, assignments)","30%","Weekly"],["Practical labs","30%","In class"],["Final project or practical exam","40%","Last week"]].map(r=>new TableRow({children:r.map((t,i)=>cell(t,aw[i]))}))]}));
ch.push(p("",{after:80}));
ch.push(p("Pass mark is 50%. Grades: Distinction 80% and above, Merit 65 to 79%, Pass 50 to 64%. Learners must attend at least 80% of sessions to qualify for a certificate."));
ch.push(h2("2.4 Certification"));
ch.push(p("Successful learners receive a Starnet Academy Certificate of Completion. Selected courses (networking, cybersecurity, cloud, Microsoft Office) also prepare learners for external vendor examinations."));
ch.push(h2("2.5 Resources Required"));
["Computer laboratory with one workstation per learner and reliable internet","Projector, whiteboard and learning management system or shared online classroom","Networking lab kit (routers, switches, cables) and PC repair toolkits","Licensed or open-source software for each course"].forEach(t=>ch.push(bl(t)));
ch.push(h2("2.6 Handling Special Technology Requests"));
ch.push(p("Requests for technologies outside the catalogue, such as a specific language or framework, follow a three-tier model:"));
[["Core courses: ","the courses in this catalogue, run on a regular intake calendar."],["Specialist electives: ","short modules that build on a core course (for example Node.js and React after Web Development). They run when at least 8 learners enrol."],["Custom or on-demand courses: ","built to a client's or group's requirements and priced separately."]].forEach(([a,x])=>ch.push(new Paragraph({numbering:{reference:"bul",level:0},spacing:{after:40},children:[new TextRun({text:a,bold:true}),new TextRun(x)]})));
ch.push(p("",{after:40}));
ch.push(p("Each request is logged, checked for demand, prerequisites and lab readiness, scoped using the standard course content and learning guide templates, then priced and scheduled. Tool versions are pinned for each intake and content is reviewed every six months."));

ch.push(new Paragraph({children:[new PageBreak()]}));
ch.push(h1("3. Detailed Course Outlines"));
C.forEach(c=>{
 ch.push(h2(c.code+": "+c.title));
 const iw=[2000,7026];
 ch.push(new Table({width:{size:W,type:WidthType.DXA},columnWidths:iw,rows:[["Level",c.level],["Duration",c.weeks+" weeks"],["Prerequisites",c.prereq],["Pathway",c.pathway],["Assessment",c.assessment]].map(r=>new TableRow({children:[cell(r[0],iw[0],{fill:LIGHT,bold:true}),cell(r[1],iw[1])]}))}));
 ch.push(h3("Learning Outcomes"));
 ch.push(p("By the end of this course, learners will be able to:",{after:60}));
 c.outcomes.forEach(t=>ch.push(bl(t)));
 ch.push(h3("Course Content"));
 const mw=[1300,W-1300];
 ch.push(new Table({width:{size:W,type:WidthType.DXA},columnWidths:mw,rows:[hdr(["Unit","Topic"],mw,TEAL),...c.units.map((u,i)=>new TableRow({children:[cell(String(i+1),mw[0]),cell(u[0],mw[1])]}))]}));
 ch.push(p("",{after:200}));
});
ch.push(h1("4. Next Steps"));
["Confirm which courses to launch first (suggested: ICT101, ICT102, ICT105 and ICT114)","Set course fees, class sizes and intake dates","Confirm instructors, laboratory equipment and software licences","Register with the relevant accreditation or vocational training authority where required","Begin marketing and learner registration"].forEach(t=>ch.push(nl(t)));

const doc=new Document({features:{updateFields:true},
 styles:{default:{document:{run:{font:"Calibri",size:22}}},paragraphStyles:[
  {id:"Heading1",name:"Heading 1",basedOn:"Normal",next:"Normal",quickFormat:true,run:{size:34,bold:true,color:NAVY,font:"Calibri"},paragraph:{spacing:{before:300,after:160},outlineLevel:0}},
  {id:"Heading2",name:"Heading 2",basedOn:"Normal",next:"Normal",quickFormat:true,run:{size:27,bold:true,color:TEAL,font:"Calibri"},paragraph:{spacing:{before:280,after:120},outlineLevel:1,keepNext:true}},
  {id:"Heading3",name:"Heading 3",basedOn:"Normal",next:"Normal",quickFormat:true,run:{size:23,bold:true,color:NAVY,font:"Calibri"},paragraph:{spacing:{before:160,after:80},outlineLevel:2,keepNext:true}}]},
 numbering:{config:[
  {reference:"bul",levels:[{level:0,format:LevelFormat.BULLET,text:"•",alignment:AlignmentType.LEFT,style:{paragraph:{indent:{left:540,hanging:270}}}}]},
  {reference:"num",levels:[{level:0,format:LevelFormat.DECIMAL,text:"%1.",alignment:AlignmentType.LEFT,style:{paragraph:{indent:{left:540,hanging:270}}}}]}]},
 sections:[{properties:{page:{size:{width:11906,height:16838},margin:{top:1300,bottom:1300,left:1440,right:1440}}},
  headers:{default:new Header({children:[new Paragraph({alignment:AlignmentType.CENTER,border:{bottom:{style:BorderStyle.SINGLE,size:6,color:TEAL,space:4}},children:[new TextRun({text:"STARNET ACADEMY",bold:true,size:18,color:NAVY}),new TextRun({text:`  |  ${ADDR}  |  Tel: ${PHONE}`,size:18,color:"595959"})]})]})},
  footers:{default:new Footer({children:[new Paragraph({alignment:AlignmentType.CENTER,children:[new TextRun({text:"Starnet Academy | ICT Course Outline | Page ",size:18,color:"7F7F7F"}),new TextRun({children:[PageNumber.CURRENT],size:18,color:"7F7F7F"})]})]})},
  children:ch}]});
Packer.toBuffer(doc).then(x=>{fs.writeFileSync("Starnet_Academy_ICT_Course_Outline_Updated.docx",x);console.log("outline ok")});
