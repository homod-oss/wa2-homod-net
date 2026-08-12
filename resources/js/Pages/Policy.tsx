export default function Policy({ title, content }: { title: string; content: string }) {
  return <main className="policy-page" dir="rtl"><article><a href="/">← العودة للرئيسية</a><h1>{title}</h1>{content.split("\n\n").map((paragraph,index)=><p key={index}>{paragraph}</p>)}</article></main>;
}
