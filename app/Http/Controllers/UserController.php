<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Product;
use App\Models\Comment;
use App\Models\Client;
use App\Models\Report;
use App\Models\Video;
use App\Models\Order;
use DB;
use Auth;
use Mail;

/**
 * The supplier (artist) dashboard. Every route here sits behind the `auth`
 * middleware, and every action only touches rows owned by the signed-in supplier.
 */
class UserController extends Controller
{
  public function index()
  {
        $userid = Auth::user()->id;
        $userprod = DB::table('product')->where('userId', $userid)->get();
        $userdata = DB::select("select * from users where id = ?", [$userid]);
       return view('user2',['userprod'=>$userprod,'userdata'=>$userdata]);
  }

    /** A product of the signed-in supplier, or a 404. */
    private function ownProduct($id): Product
    {
        return Product::where('id', $id)->where('userId', Auth::id())->firstOrFail();
    }

    /** An order placed with the signed-in supplier, or a 404. */
    private function ownOrder($id): Order
    {
        return Order::where('id', $id)->where('userId', Auth::id())->firstOrFail();
    }

    /**
     * Saves an uploaded product photo under public/img and returns its file name.
     * Only real images are accepted, and the name is generated, never taken from user input.
     */
    private function storeProductPhoto(Request $request, Product $p): ?string
    {
        if(!$request->hasFile('photo')){
            return null;
        }
        $request->validate(['photo' => 'image|mimes:jpg,jpeg,png,gif,webp|max:5120']);
        $file = $request->file('photo');
        $file_name = 'product_'.$p->id.'_'.Str::random(8).'.'.$file->extension();
        $file->move(public_path('img'), $file_name);
        return $file_name;
    }

    private function validateProduct(Request $request): void
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'type' => 'required|integer|exists:categories,id',
            'stock' => 'required|integer|min:0',
            'height' => 'required|numeric|min:0',
            'width' => 'required|numeric|min:0',
            'description' => 'required|string|max:5000',
        ]);
    }

    public function addproduct(Request $request){
      $this->validateProduct($request);
      $request->validate(['delivery_time' => 'nullable|integer|min:0|max:365']);

      // The form sends the unit as delivery_date_type; delivery_type is the old name.
      $unit=$request->input('delivery_date_type', $request->delivery_type);
      $time=(int)$request->delivery_time;
      if($unit=='Week'){
        $time=$time*7;
      }

      $p = Product::create(['name' => $request->name,
                          'userId'=>Auth::user()->id,
                          'price' => $request->price,
                          'description' => $request->description,
                          'height' => $request->height,
                          'width' => $request->width,
                          'stock' => $request->stock,
                          'categoryId'=>$request->type,
                          'validated'=>'no',
                          'sales_after_promotion'=>0,
                          'our_stock'=>0,
                          'promotion'=>0,
                          'expecting_delivery_time'=>$time,
                          'delivery_time_type'=>'days',
                      ]);
      $photo=$this->storeProductPhoto($request, $p);
      if($photo){
        $p->photo = $photo;
        $p->save();
      }

      // Everything the supplier typed is escaped before it goes back into the page.
      $name=e($p->name);
      $description=e($p->description);
      $price=e($p->price);
      $row="<td id='box_$p->id'><div class='box' id='box' style='display:relative'>
          <div class='front'>";
      if($p->photo != null)
        $row.= "<img src='img/".e($p->photo)."' style='width:300px;height:240px;border-radius:20px' alt=''>";
      else
        $row.="<h2 style='font-size:20px'>No Preview Photo</h2>";

      $row.="</div>
      <div class='back'>
        <h1 style='font-family:Calibri;color:#618685'>$name</h1>
        <h5 style='font-family:Calibri;color:#618685;font-family:bold;font-size:20px'>$description</h5>
        <p style='font-family:Calibri;color:#618685;font-size:20px'>$price $
        <button type='button' onclick='' style='margin-left:5px;padding:10px;border:0;background-color:transparent'><img src='img/edit.png' style='border-radius:6px;background-color:lightblue;height:30px;width:33px;opacity:0.5;cursor:pointer;float:right'></button></p>
        </div>
      </div></td>";

      return response()->json([
        'success' => true,
        'row' =>$row
      ]);
    }

    public function addvideo(Request $request)
    {
        $request->validate([
            'video' => 'required|file|mimetypes:video/mp4,video/quicktime,image/gif|max:50000',
            'caption' => 'nullable|string|max:500',
        ]);
        $v = new Video;
        $v->userId = Auth::user()->id;
        $v->caption = $request->caption;
        $v->comments = json_encode([]);
        $v->reported = 0;
        $v->save();

        $file = $request->file('video');
        $file->move(public_path('videos'), $v->id.".".$file->extension());

        return redirect()->back()->with('videosuccess', 'Video uploaded successfully.');
    }

    public function returnProduct(Request $request){
      $p = $this->ownProduct($request->id);
        return response()->json([
            'name' =>$p->name,
            'price' =>$p->price,
            'type' =>$p->categoryId,
            'photo' =>$p->photo,
            'width' =>$p->width,
            'height' =>$p->height,
            'stock' =>$p->stock,
            'promotion' =>$p->promotion,
            'description' =>$p->description,
            'id' =>$p->id
        ]);
    }

    public function updateProduct(Request $request){
      $this->validateProduct($request);
      $request->validate(['promotion' => 'nullable|numeric|min:0|max:100']);

      $p = $this->ownProduct($request->id);
      $oldP=$p->promotion;
      $p->name=$request->name;
      $p->categoryId=$request->type;
      $p->price=$request->price;
      $p->width=$request->width;
      $p->height=$request->height;
      $p->stock=$request->stock;
      $p->promotion=$request->promotion ?? 0;
      $p->description=$request->description;
      $photo=$this->storeProductPhoto($request, $p);
      if($photo){
        $p->photo = $photo;
      }
      $p->save();

      $newP=$p->promotion;
      $newprice=$p->finalPrice();
      if($oldP < $newP && $p->validated =='yes'){
        $subscribers=json_decode(Auth::user()->subscribers ?? '[]', true) ?: [];
        foreach($subscribers as $a){
          $c=Client::find($a);
          if(!$c){
            continue;
          }

          $data = [
            'recipient'=>$c->email,
            'replyTo'=>Auth::user()->email,
            'fromName'=>Auth::user()->name,
            'subject'=>'New Promotion',
            'photo'=>$p->photo,
            'description'=>$p->description,
            'price'=>$p->price,
            'newprice'=>"New Price: $".$newprice,
            'body'=>'Hello '.$c->name.', '.Auth::user()->name.' has made a new offer on a product.'
          ];

          Mail::send('layouts.email-newProduct', $data, function($message) use ($data) {
            $message->to($data['recipient'])
            ->replyTo($data['replyTo'],$data['fromName'])
            ->subject($data['subject']);
          });
        }
      }

      return response()->json([
        'success' =>'Product successfully updated.'
      ]);

    }

    public function deleteProduct(Request $request){
        $this->ownProduct($request->id)->delete();
        return response()->json([
            'success' =>'Product has been deleted'
        ]);
    }

    public function confirmOrder(Request $request){
        // The delivery date is required; an empty one used to crash the save.
        if(!$request->filled('delTime') || strtotime($request->delTime) === false){
          return response()->json([
            'error' =>'Pick a delivery date before confirming the order.'
          ]);
        }
        $o = $this->ownOrder($request->id);
        $product = Product::find($o->productId);
        $o->status = "confirmed";
        $o->expecting_delivery_date = $request->delTime;
        $o->save();
        if($product != null){
          $product->soldno = $product->soldno + 1;
          $product->stock = max(0, $product->stock - $o->quantity);
          $product->save();
        }
        return response()->json([
          'success' =>'Order Confirmed'
        ]);
    }

    public function ready(Request $request){
        $o = $this->ownOrder($request->id);
        $o->status = "Packed";
        $o->save();
        return response()->json([
          'success' =>'Order is ready to be delivered!'
        ]);
    }

    public function cancelOrder(Request $request){
        $o = $this->ownOrder($request->id);
        $o->status = 'Sorry but the product you ordered is not available now.';
        $o->save();
        return response()->json([
          'success' =>'Order cancelled.'
        ]);
    }

    public function Comment(Request $request){
      $product=$this->ownProduct($request->id);
      $c = Comment::where('productId','=',$product->id)->get();
      return view('comments',['comments'=>$c,'product'=>$product]);
    }

    public function removeComment(Request $request){
        // Suppliers can remove comments on their own products only.
        $c = Comment::findOrFail($request->id);
        $this->ownProduct($c->productId);
        $c->delete();
        return response()->json([
            'success' =>'Comment has been removed'
        ]);
    }

    public function returnSales(Request $request){
      $request->validate([
        'dateFrom' => 'required|date',
        'dateTo' => 'required|date',
      ]);
      // The admin panel reuses this route to look at one supplier's sales.
      $id = (Auth::user()->role == '1' && $request->filled('id')) ? (int)$request->id : Auth::user()->id;

      $delivered = function() use ($request) {
        return DB::table('orders')->where('status','=','Delivered')
          ->where('updated_at','>',$request->dateFrom)->where('updated_at','<',$request->dateTo);
      };

      $div="<div class='year-stats'>";
      $sales = $delivered()->where("userId","=",$id)->sum('total_price');
      $products = $delivered()->select('productId')->where("userId","=",$id)->distinct()->get();

      foreach($products as $up){
        $pSales=(int)$delivered()->where("productId","=",$up->productId)->sum('quantity');
        $prod=DB::table('product')->where("id","=",$up->productId)->first();
        $name=e($prod->name ?? 'Deleted product');
        $div.="<div class='month-group'>
          <p class='month'>$name</p>
          <div class='bar' style='height:".$pSales."0px' title='$pSales'></div>$pSales
          </div>";
      }

      $sales=e($sales);
      $div.="</div>
          <div class='info'>
            <p>Total sales :<span>   $ $sales</span></p>
          </div>";

      return response()->json([
        'success' =>$div
      ]);
    }

    /** Report key of the signed-in supplier, as stored in the report table. */
    private function reporterKey(): string
    {
        return 'Supplier: '.Auth::id();
    }

    public function reportClient(Request $request){
        $request->validate([
          'clientid' => 'required|integer|exists:client,id',
          'reportmessage' => 'required|string|max:2000',
        ]);
        Report::create(['from' => $this->reporterKey(),
                        'to' => 'client: '.$request->clientid,
                        'reason' => $request->reportmessage,
                        'blocked' => 'No'
                    ]);
        return response()->json([
            'success' => 'Client has been reported.'
            ]);
    }

    private function setClientBlocked(Request $request, string $blocked): void
    {
        $request->validate(['clientid' => 'required|integer|exists:client,id']);
        $r = Report::firstOrNew(
          ['from' => $this->reporterKey(), 'to' => 'client: '.$request->clientid],
          ['reason' => 'Blocked']
        );
        $r->blocked = $blocked;
        $r->save();
    }

    public function blockClient(Request $request){
        $this->setClientBlocked($request, 'Yes');
        $row="This client is blocked by you.
        <button type='button' value='' onclick='unblock()' class='btn btn-info' style='background-color:#17a2b8;color:#fff;cursor:pointer'>Unblock</button>";
        return response()->json([
            'success' => $row
            ]);
    }

    public function unblockClient(Request $request){
        $this->setClientBlocked($request, 'No');
        return response()->json([
            'success' => "You unblocked this account."
            ]);
    }

}
