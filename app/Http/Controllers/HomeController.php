<?php

namespace App\Http\Controllers;
use Session;
use Illuminate\Http\Request;
use DB;
use Mail;
use App\Models\Product;
use App\Models\User;
use App\Models\Category;
use App\Models\Client;
use App\Models\Report;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {

    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index()
    {
        $clientemail = session()->get('clientemail');
        $email = session()->get('email');

        // The view expects one-row arrays (or empty arrays when nobody is logged in).
        $user = DB::table('users')->where('email', $email)->get()->all();
        $client = DB::table('client')->where('email', $clientemail)->get()->all();

        $prod=DB::table('product')
          ->where(function ($query) {
              $query->where('our_stock', '>', 0)
                    ->orWhere('stock', '>', 0);
          })
          ->where('validated', '=', 'yes')
          ->get();

        $categories=Category::all();
        return view('home',['products'=>$prod,'client'=>$client,'user'=>$user,'categories'=>$categories]);
    }

    public function returnProduct(Request $request){
        $product = DB::select("select product.id,product.name,product.userId,product.photo,product.price,product.promotion,product.width,product.height,product.description,product.categoryId,product.stock,
        users.name as username,categories.name as type from product
        left join users on product.userId=users.id
        left join categories on product.categoryId=categories.id where product.id=?",[ $request->id ]);

        if($product != null)
          return view ('product',['product'=>$product]);
        else
          abort(404);
    }

    public function explorevideos(){
        $videos = DB::select("select videos.id,videos.caption,videos.userId,videos.comments,videos.created_at,
        users.name as username from videos left join users on videos.userId=users.id");

        return view ('videos',['videos'=>$videos]);
    }

    public function userprofile(Request $request)
    {
        $user = User::findOrFail($request->id);

        $userproducts = DB::table('product')
          ->select('product.id','product.name', DB::raw('SUM(productsrate.rate) / COUNT(productsrate.productId) as rating'))
          ->leftjoin('productsrate', 'product.id', '=', 'productsrate.productId')
          ->groupBy('product.id', 'product.name')
          ->orderBy('soldno', 'desc')
          ->orderBy('rating', 'desc')
          ->where('userId','=',$user->id)
          ->take(5)
          ->get();

        return view ('userprofile',['user'=>$user,'userproducts'=>$userproducts]);
    }

    public function returnCategoryToHome(Request $request){
        $cat = Category::find($request->id);
        return response()->json([
            'categoryValue' => $cat->name
            ]);
    }

    public function reportUser(Request $request){
        $request->validate([
            'id' => 'required|integer|exists:users,id',
            'reportmessage' => 'required|string|max:2000',
        ]);
        // The reporter is always the buyer signed in on this session.
        Report::create(['from' => 'client: '.$this->currentClient()->id,
                        'to' => 'user: '.$request->id,
                        'reason' => $request->reportmessage,
                        'blocked' => 'No'
                    ]);
        return response()->json([
            'success' => 'Supplier has been reported.'
            ]);
    }

    public function blockUser(Request $request){
        $request->validate(['id' => 'required|integer|exists:users,id']);
        // Same keys as reportUser, so blocking marks the buyer's report on this supplier.
        $r = Report::firstOrNew(
            ['from' => 'client: '.$this->currentClient()->id, 'to' => 'user: '.$request->id],
            ['reason' => 'Blocked']
        );
        $r->blocked='Yes';
        $r->save();

        return response()->json([
            'success' => 'Supplier has been blocked.'
        ]);
    }

    public function search(Request $request)
    {
        $search_query = trim((string)$request->search_query);
        if($search_query==''){
          return response()->json(['results'=> '']);
        }

        // Only show what the storefront shows: real suppliers and approved products.
        $users=DB::table('users')->where('role','!=','1')->where('name','LIKE','%'.$search_query.'%')->take(10)->get();
        $products=DB::table('product')->where('validated','=','yes')->where('name','LIKE','%'.$search_query.'%')->take(10)->get();

        $results="<div class='dropdown-menu' id='dropdown-menu2' style='display:block;position:absolute' aria-labelledby='dropdownMenu2'>";
        if($users->isEmpty() && $products->isEmpty()){
          $results.="No results found.";
        }
        else{
          // Names are typed by users, so they are escaped before going into the HTML.
          $results.="<h3 disabled>Suppliers</h3>";
          foreach($users as $u){
            $results .= "<p><a href='".url('/userprofile/'.(int)$u->id)."'>".e($u->name)."</a></p>";
          }
          $results.="<h3>Products</h3>";
          foreach($products as $p){
            $results .= "<p><a class='atop' href='".url('/product/'.(int)$p->id)."'>".e($p->name)."</a></p>";
          }
        }
        $results.="</div>";
        return response()->json([
          'results'=> $results
        ]);

    }

    public function contact(Request $request){
      $request->validate([
        'name' => 'required|string|max:255',
        'email' => 'required|email|max:255',
        'subject' => 'required|string|max:150',
        'message' => 'required|string|max:5000',
      ]);
      $info = [
        'recipient'=>config('mail.contact_address'),
        'replyTo'=>$request->email,
        'fromName'=>$request->name,
        'subject'=>$request->subject,
        'text'=> $request->message,
        'body'=>'Hello, a new message: From '.$request->name.':'
      ];

      // Sent from the site's own address (MAIL_FROM_ADDRESS); replies go to the visitor.
      Mail::send('layouts.email-homeContact', $info, function($message) use ($info) {
        $message->to($info['recipient'])
        ->replyTo($info['replyTo'],$info['fromName'])
        ->subject($info['subject']);
      });

        return response()->json([
          'success' => 'Your email has been sent!'
        ]);
    }


}
